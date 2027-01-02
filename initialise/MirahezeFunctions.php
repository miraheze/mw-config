<?php

use MediaWiki\Config\SiteConfiguration;
use MediaWiki\Context\IContextSource;
use MediaWiki\JobQueue\Jobs\CdnPurgeJob;
use MediaWiki\MediaWikiServices;
use MediaWiki\Registration\ExtensionProcessor;
use MediaWiki\Registration\ExtensionRegistry;
use Miraheze\ManageWiki\Helpers\Factories\ModuleFactory;
use Wikimedia\Rdbms\IReadableDatabase;
use Wikimedia\StaticArrayWriter;

class MirahezeFunctions {

	public readonly string $dbname;
	public readonly string $realm;
	public readonly string $server;
	public readonly string $sitename;
	public readonly string $version;

	public readonly array $wikiDBClusters;
	public readonly bool $missing;

	private static array $activeExtensions;
	private static string $currentDatabase;

	public static array $disabledExtensions = [];

	private const array ALLOWED_DOMAINS = [
		'default' => [
			'miraheze.org',
			'wikitide.org',
		],
		'beta' => [
			'mirabeta.org',
			'nexttide.org',
		],
	];

	private const string BETA_HOSTNAME = 'test151';

	private const string CACHE_DIRECTORY = '/srv/mediawiki/cache';

	private const array CENTRAL_DATABASE = [
		'default' => 'metawiki',
		'beta' => 'metawikibeta',
	];

	private const array DEFAULT_SERVER = [
		'default' => 'miraheze.org',
		'beta' => 'mirabeta.org',
	];

	private const array SHARED_DOMAIN = [
		'default' => 'auth.miraheze.org',
		'beta' => 'auth.mirabeta.org',
	];

	/** How long a wiki redirect is cached in Varnish, in seconds. */
	private const int REDIRECT_MAX_AGE = 300;

	private const array GLOBAL_DATABASE = [
		'default' => 'mhglobal',
		'beta' => 'testglobal',
	];

	private const array INCIDENTS_DATABASE = [
		'default' => 'incidents',
		'beta' => 'testglobal',
	];

	private const string MEDIAWIKI_DIRECTORY = '/srv/mediawiki/';

	public const array MEDIAWIKI_VERSIONS = [
		'alpha' => '1.47',
		'beta' => '1.47',
		'stable' => '1.47',
	];

	public const array SUFFIXES = [
		'wiki' => self::ALLOWED_DOMAINS['default'],
		'wikibeta' => self::ALLOWED_DOMAINS['beta'],
	];

	public function __construct() {
		self::setupSiteConfiguration();
		self::handleWikiRedirect();
		$this->dbname = self::getCurrentDatabase();

		$expectedSuffix = php_uname( 'n' ) === self::BETA_HOSTNAME ? 'wikibeta' : 'wiki';
		if ( !str_ends_with( $this->dbname, $expectedSuffix ) ) {
			if ( MW_ENTRY_POINT === 'cli' ) {
				fwrite( STDERR, 'INVALID DATABASE! YOU CAN NOT USE THE DATABASE OF A DIFFERENT REALM!' . PHP_EOL );
				exit( 2 );
			}

			require_once self::MEDIAWIKI_DIRECTORY . 'ErrorPages/MissingWiki.php';
		}

		$this->wikiDBClusters = self::getDatabaseClusters();

		$sitenames = self::getSitenames();

		$this->server = self::getServer();
		$this->sitename = self::getSiteName( $sitenames );
		$this->missing = self::isMissing();
		$this->realm = self::getRealm();
		$this->version = self::getMediaWikiVersion();

		$this->setDatabase();
		$this->setServers();
		$this->setSiteNames( $sitenames );
	}

	/**
	 * Sends requests for an old address of a wiki to the one it uses now.
	 * Most of these redirects are managed by CreateWiki.
	 */
	private static function handleWikiRedirect(): void {
		if ( PHP_SAPI === 'cli' || defined( 'MW_DB' ) ) {
			return;
		}

		$redirect = self::getWikiRedirect( strtolower( $_SERVER['HTTP_HOST'] ?? '' ) );
		if ( $redirect === null ) {
			return;
		}

		$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
		if ( !str_starts_with( $requestUri, '/' ) ) {
			$requestUri = '/';
		}

		// Varnish uses this to leave our cache times alone.
		header( 'X-Wiki-Redirect: 1' );

		if ( !in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', [ 'GET', 'HEAD' ], true ) ) {
			// A 301 would turn the request into a GET and lose the body.
			header( 'Cache-Control: no-store' );
			header( 'Location: ' . $redirect['url'] . $requestUri, true, 308 );
			exit();
		}

		$maxAge = self::REDIRECT_MAX_AGE;
		if ( $redirect['expiry'] !== null ) {
			// Never cache it for longer than it exists or the name can not be reused cleanly.
			$maxAge = min( $redirect['expiry'] - time(), $maxAge );
		}

		// If this was in browsers, changing it back would cause a loop.
		header( "Cache-Control: public, s-maxage=$maxAge, max-age=0" );
		header( 'Location: ' . $redirect['url'] . $requestUri, true, 301 );
		exit();
	}

	/**
	 * @return ?array{url: string, expiry: ?int}
	 */
	public static function getWikiRedirect( string $hostname ): ?array {
		$parts = explode( '.', $hostname, 2 );
		if ( $parts[0] === 'www' ) {
			$parts = explode( '.', $parts[1] ?? '', 2 );
		}

		[ $subdomain, $domain ] = $parts + [ '', '' ];

		$suffix = array_find_key(
			self::SUFFIXES,
			static fn ( array $domains ): bool => in_array( $domain, $domains, true )
		);

		// Custom domains are stored in full and have no domain.
		$source = $suffix === null ? $hostname : self::getDatabaseName( $subdomain, $suffix );
		$data = $suffix === null ? [] : self::readDbListFile( 'databases', false, $source );
		if ( $data ) {
			// This wiki exists so all we have to do is make sure it is on the right domain.
			$isPrimary = ( $data['d'] ?? $domain ) === $domain;
			if (
				!isset( $data['u'] ) ||
				// Only leave the primary domain if we know that the custom one works.
				( $isPrimary && ( $data['w'] ?? false ) !== true ) ||
				self::readDbListFile( 'databases', true, "https://$hostname", true )
			) {
				return null;
			}

			return [
				'url' => self::getWorkingUrl( $source, $data ),
				'expiry' => null,
			];
		}

		$redirects = @include self::CACHE_DIRECTORY . '/redirects.php';
		$redirect = $redirects['redirects'][$source] ?? null;
		if ( !isset( $redirect['d'] ) ) {
			return null;
		}

		// The main domain would have redirected to any other one before a wiki was renamed.
		$domains = match ( true ) {
			$suffix === null => [ '' ],
			$domain === self::SUFFIXES[$suffix][0] => self::SUFFIXES[$suffix],
			default => [ $domain ],
		};

		if ( !in_array( $redirect['d'], $domains, true ) ) {
			return null;
		}

		$expiry = $redirect['e'] ?? null;
		if ( $expiry !== null && $expiry <= time() ) {
			return null;
		}

		// An existing wiki always wins, including one that uses this as its custom domain.
		$databases = self::getLocalDatabases();
		$target = $redirect['t'];
		if (
			in_array( $source, $databases, true ) ||
			in_array( self::getCurrentDatabase(), $databases, true ) ||
			!in_array( $target, $databases, true )
		) {
			return null;
		}

		$data = self::readDbListFile( 'databases', false, $target );
		$url = isset( $data['u'] ) ? self::getWorkingUrl( $target, $data ) : null;
		if ( $url === null ) {
			// Deleted wikis are not in this list and never have a custom domain here.
			$realm = self::getRealm( $target );
			$suffix = $realm === 'default' ? 'wiki' : 'wikibeta';
			$url = 'https://' . self::getSubdomain( $target, $suffix ) . '.' . self::DEFAULT_SERVER[$realm];
		}

		return [
			'url' => $url,
			'expiry' => $expiry,
		];
	}

	/**
	 * The address of a wiki, or its primary domain while its custom domain does not work.
	 */
	private static function getWorkingUrl( string $database, array $data ): string {
		if ( ( $data['w'] ?? true ) === true ) {
			return $data['u'];
		}

		return self::getServerForWiki( self::getRealm( $database ), $database, $data['d'] ?? null ) ?? $data['u'];
	}

	public static function getLocalDatabases(): array {
		global $wgLocalDatabases;
		static $databases = null;

		self::$currentDatabase ??= self::getCurrentDatabase();

		// We need the CLI *and* the web to be able to access 'deleted' wikis
		$databases ??= [
			...self::readDbListFile( 'databases' ),
			...self::readDbListFile( 'deleted' ),
		];

		$wgLocalDatabases = $databases;
		return $databases;
	}

	public static function readDbListFile(
		string $dblist,
		bool $onlyDBs = true,
		?string $database = null,
		bool $fromServer = false
	): array|string {
		// Fast-path shortcut: if we're only requesting DB name and not resolving from server
		if ( $database && $onlyDBs && !$fromServer ) {
			return $database;
		}

		$databasesArray = @include self::CACHE_DIRECTORY . "/$dblist.php";
		if ( $databasesArray === false || $databasesArray === [] ) {
			return [];
		}

		// Lookup a single database by server URL
		if ( $database ) {
			if ( $fromServer ) {
				$server = $database;
				$database = '';
				foreach ( $databasesArray['databases'] ?? [] as $key => $data ) {
					if ( isset( $data['u'] ) && $data['u'] === $server ) {
						$database = $key;
						break;
					}
				}

				if ( $onlyDBs ) {
					return $database;
				}
			}

			return $databasesArray['databases'][ $database ] ?? '';
		}

		// Return the full list of databases
		$databases = $databasesArray['databases'] ?? [];

		global $wgDatabaseClustersMaintenance;
		if ( $wgDatabaseClustersMaintenance ) {
			$databases = array_filter(
				$databases,
				static function ( array $data, string $key ): true {
					global $wgDBname, $wgDatabaseClustersMaintenance;

					if (
						$wgDBname &&
						$key === $wgDBname &&
						MW_ENTRY_POINT !== 'cli' &&
						in_array( $data['c'] ?? null, $wgDatabaseClustersMaintenance, true )
					) {
						require_once self::MEDIAWIKI_DIRECTORY . 'ErrorPages/DatabaseMaintenance.php';
					}

					return true;
				}, ARRAY_FILTER_USE_BOTH
			);
		}

		return $onlyDBs ? array_keys( $databases ) : $databases;
	}

	public static function setupSiteConfiguration(): void {
		global $wgConf;
		$wgConf = new SiteConfiguration();

		$wgConf->suffixes = array_keys( self::SUFFIXES );
		$wgConf->wikis = self::getLocalDatabases();
	}

	public static function getRealm( ?string $database = null ): string {
		$database ??= self::$currentDatabase ??= self::getCurrentDatabase();
		$suffix = array_key_first( self::SUFFIXES );
		return str_ends_with( $database, $suffix ) ? 'default' : 'beta';
	}

	public static function getCurrentSuffix(): string {
		$default = self::DEFAULT_SERVER[ self::getRealm() ];
		foreach ( self::SUFFIXES as $suffix => $domains ) {
			// Skip linear scans when not necessary
			foreach ( $domains as $domain ) {
				if ( $domain === $default ) {
					return $suffix;
				}
			}
		}
	}

	public static function getServers( ?string $database = null, bool $deleted = false ): array|string {
		global $wgConf;

		// Return explicitly set server for a specific database
		if ( $database !== null ) {
			$server = $wgConf->get( 'wgServer', $database );
			if ( $server ) {
				return $server;
			}

			if ( !empty( $wgConf->settings['wgServer'] ) && count( $wgConf->settings['wgServer'] ) > 1 ) {
				return 'https://' . self::DEFAULT_SERVER[ self::getRealm() ];
			}
		}

		// If we're not querying a specific DB and wgServer is set globally, return that
		if ( !empty( $wgConf->settings['wgServer'] ) && count( $wgConf->settings['wgServer'] ) > 1 ) {
			return $wgConf->settings['wgServer'];
		}

		$servers = [];
		static $default = null;

		self::$currentDatabase ??= self::getCurrentDatabase();
		$realm = self::getRealm();

		// Load database list
		$databases = self::readDbListFile( 'databases', false, $database );
		if ( $deleted && $databases ) {
			$databases += self::readDbListFile( 'deleted', false, $database );
		}

		if ( $database !== null ) {
			if ( $database !== 'default' ) {
				foreach ( self::SUFFIXES as $suffix => $domains ) {
					if ( str_ends_with( $database, $suffix ) ) {
						if ( isset( $databases['u'] ) ) {
							return self::getWorkingUrl( $database, $databases );
						}

						$defaultServer = $databases['d'] ?? self::DEFAULT_SERVER[$realm];

						return 'https://' . self::getSubdomain( $database, $suffix ) . '.' . $defaultServer;
					}
				}
			}

			$default ??= 'https://' . self::DEFAULT_SERVER[$realm];
			return $default;
		}

		// Build list of all known wiki URLs
		foreach ( $databases as $db => $data ) {
			if ( isset( $data['u'] ) ) {
				$servers[$db] = self::getWorkingUrl( $db, $data );
				continue;
			}
			$server = self::getServerForWiki( $realm, $db, $data['d'] ?? null );
			if ( $server !== null ) {
				$servers[$db] = $server;
			}
		}

		$default ??= 'https://' . self::DEFAULT_SERVER[$realm];
		$servers['default'] = $default;

		return $servers;
	}

	private static function getServerForWiki( string $realm, string $wiki, ?string $default ): ?string {
		foreach ( self::SUFFIXES as $suffix => $domains ) {
			if ( str_ends_with( $wiki, $suffix ) ) {
				$defaultServer = $default ?? self::DEFAULT_SERVER[$realm];

				return 'https://' . self::getSubdomain( $wiki, $suffix ) . '.' . $defaultServer;
			}
		}
		return null;
	}

	public static function getDatabaseName( string $subdomain, string $suffix ): string {
		return str_replace( '-', '_', $subdomain ) . $suffix;
	}

	public static function getSubdomain( string $database, string $suffix ): string {
		return str_replace( '_', '-', substr( $database, 0, -strlen( $suffix ) ) );
	}

	/**
	 * Existence check for InterwikiDispatcher rules, used as wikiExistsCallback.
	 * Subdomains use hyphens where database names use underscores.
	 */
	public static function doesInterwikiWikiExist( array $rule, string $wiki, string $language ): bool {
		global $wgLocalDatabases;

		$dbname = $language === '' ? ( $rule['dbname'] ?? null ) : ( $rule['dbnameInt'] ?? null );
		if ( $dbname === null ) {
			return true;
		}

		$dbname = str_replace( '$2', self::getDatabaseName( $wiki, '' ), $dbname );
		$dbname = str_replace( '$3', $language, $dbname );

		return in_array( $dbname, $wgLocalDatabases, true );
	}

	public static function getCurrentDatabase( bool $ignorePrimary = false ): string {
		if ( defined( 'MW_DB' ) ) {
			return MW_DB;
		}

		$hostname = $_SERVER['HTTP_HOST'] ?? 'undefined';
		if ( $hostname === 'auth.miraheze.org' || $hostname === 'auth.mirabeta.org' ) {
			$requestUri = $_SERVER['REQUEST_URI'];
			$pathBits = explode( '/', $requestUri, 3 );
			if ( count( $pathBits ) < 3 ) {
				print_r( "Invalid request URI (requestUri=$requestUri), can't determine language.\n" );
				exit( 1 );
			}
			[ , $dbname, ] = $pathBits;
			// No validation of $dbname at this point - if it's invalid, an error will be produced
			return $dbname;
		}

		static $database = null;
		$database ??= self::readDbListFile( 'databases', true, 'https://' . $hostname, true );

		if ( $database ) {
			return $database;
		}

		// Explode the hostname to get potential subdomain + suffix
		$parts = explode( '.', $hostname, 2 );
		if ( $parts[0] === 'www' ) {
			$parts = explode( '.', $parts[1], 2 );
		}

		[ $subdomain, $domain ] = $parts + [ '', '' ];
		foreach ( self::SUFFIXES as $suffix => $sites ) {
			if (
				$domain === $sites[ array_search( $domain, $sites, true ) ] &&
				( $ignorePrimary || $domain === self::getPrimaryDomain( $subdomain . $suffix ) )
			) {
				return self::getDatabaseName( $subdomain, $suffix );
			}
		}

		return '';
	}

	public function getAllowedDomains(): array {
		return self::ALLOWED_DOMAINS[$this->realm];
	}

	public function getCentralDatabase(): string {
		return self::CENTRAL_DATABASE[$this->realm];
	}

	public function getGlobalDatabase(): string {
		return self::GLOBAL_DATABASE[$this->realm];
	}

	public function getIncidentsDatabase(): string {
		return self::INCIDENTS_DATABASE[$this->realm];
	}

	public function isBeta(): bool {
		return str_starts_with( wfHostname(), 'test' );
	}

	public function setDatabase(): void {
		global $wgConf, $wgDBname, $wgVirtualDomainsMapping;

		$wgConf->settings['wgDBname'][$this->dbname] = $this->dbname;
		$wgDBname = $this->dbname;

		$wgVirtualDomainsMapping['virtual-createwiki'] = [
			'db' => $this->getGlobalDatabase(),
		];

		$wgVirtualDomainsMapping['virtual-managewiki'] = [
			'db' => $this->getGlobalDatabase(),
		];
	}

	public static function getDatabaseClusters(): array {
		static $allDatabases = null;
		static $deletedDatabases = null;

		$allDatabases ??= self::readDbListFile( 'databases', false );
		$deletedDatabases ??= self::readDbListFile( 'deleted', false );

		$res = [];
		foreach ( $allDatabases as $db => $data ) {
			$res[$db] = $data['c'];
		}
		foreach ( $deletedDatabases as $db => $data ) {
			$res[$db] = $data['c'];
		}
		return $res;
	}

	public static function getPrimaryDomain( string $database ): string {
		$primaryDomain = self::readDbListFile( 'databases', false, $database )['d'] ?? null;
		return $primaryDomain ?? self::DEFAULT_SERVER[self::getRealm( $database )];
	}

	public function getSharedDomain(): string {
		return self::SHARED_DOMAIN[$this->realm];
	}

	public static function getDefaultServer( ?string $database = null ): string {
		static $realm = null;
		$realm ??= self::getRealm( $database );

		return self::DEFAULT_SERVER[$realm];
	}

	public static function getServer(): string {
		self::$currentDatabase ??= self::getCurrentDatabase();
		return self::getServers( self::$currentDatabase ?: 'default' );
	}

	public function setServers(): void {
		global $wgConf, $wgServer;

		$wgConf->settings['wgServer'] = self::getServers( null, true );
		$wgServer = $this->server;
	}

	public function setSiteNames( array $sitenames ): void {
		global $wgConf, $wgSitename;

		$wgConf->settings['wgSitename'] = $sitenames;
		$wgSitename = $this->sitename;
	}

	public static function getSiteNames(): array {
		static $allDatabases = null;
		static $deletedDatabases = null;

		$allDatabases ??= self::readDbListFile( 'databases', false );
		$deletedDatabases ??= self::readDbListFile( 'deleted', false );

		$databases = [ ...$allDatabases, ...$deletedDatabases ];
		if ( !$databases ) {
			return [ 'default' => 'No sitename set.' ];
		}

		$siteNames = array_combine(
			array_keys( $databases ),
			array_column( $databases, 's' )
		) ?: [];

		$siteNames['default'] = 'No sitename set.';
		return $siteNames;
	}

	public static function getSiteName( array $sitenames ): string {
		self::$currentDatabase ??= self::getCurrentDatabase();
		return $sitenames[ self::$currentDatabase ] ?? $sitenames['default'];
	}

	public static function getDefaultMediaWikiVersion(): string {
		return ( php_uname( 'n' ) === self::BETA_HOSTNAME && isset( self::MEDIAWIKI_VERSIONS['beta'] ) ) ? 'beta' : 'stable';
	}

	public static function getMediaWikiVersion( ?string $database = null ): string {
		$envVersion = getenv( 'MIRAHEZE_WIKI_VERSION' );
		if ( $envVersion ) {
			return $envVersion;
		}

		if ( $database ) {
			return self::readDbListFile( 'databases', false, $database )['v']
				?? self::MEDIAWIKI_VERSIONS[ self::getDefaultMediaWikiVersion() ];
		}

		if ( PHP_SAPI === 'cli' ) {
			$parts = explode( '/', $_SERVER['SCRIPT_NAME'] );
			$version = $parts[3] ?? null;

			if ( $version && in_array( $version, self::MEDIAWIKI_VERSIONS, true ) ) {
				return $version;
			}
		}

		static $version = null;

		self::$currentDatabase ??= self::getCurrentDatabase();
		$version ??= self::readDbListFile( 'databases', false, self::$currentDatabase )['v'] ?? null;

		return $version ?? self::MEDIAWIKI_VERSIONS[ self::getDefaultMediaWikiVersion() ];
	}

	public static function getMediaWiki( string $file ): string {
		global $IP;

		$IP = self::MEDIAWIKI_DIRECTORY . self::getMediaWikiVersion();

		chdir( $IP );
		putenv( "MW_INSTALL_PATH=$IP" );

		return $IP . '/' . $file;
	}

	public static function isMissing(): bool {
		global $wgConf;

		self::$currentDatabase ??= self::getCurrentDatabase();
		return !in_array( self::$currentDatabase, $wgConf->wikis, true );
	}

	public static function getCacheArray(): array {
		self::$currentDatabase ??= self::getCurrentDatabase();

		$filePath = self::CACHE_DIRECTORY . '/' . self::$currentDatabase . '.php';
		$cacheData = @include $filePath;

		// If we don't have a cache file, return an empty array
		if ( $cacheData === false ) {
			return [];
		}

		return $cacheData;
	}

	public static function getConfigGlobals(): array {
		global $wgDBname, $wgConf;

		// Try configuration cache
		$confCacheFileName = "config-$wgDBname.php";

		// To-Do: merge ManageWiki cache with main config cache,
		// to automatically update when ManageWiki is updated
		$confActualMtime = max(
			filemtime( __DIR__ . '/../LocalSettings.php' ),
			filemtime( __DIR__ . '/../ManageWikiExtensions.php' ),
			filemtime( __DIR__ . '/../ManageWikiNamespaces.php' ),
			filemtime( __DIR__ . '/../ManageWikiSettings.php' ),
			filemtime( __FILE__ ),
			filemtime( MW_INSTALL_PATH . '/includes/Defines.php' ),
			@filemtime( self::CACHE_DIRECTORY . "/$wgDBname.php" )
		);

		static $globals = null;
		$globals ??= self::readFromCache(
			self::CACHE_DIRECTORY . "/$confCacheFileName",
			'globals', $confActualMtime
		);

		if ( !$globals ) {
			// Merge ManageWiki cache into wgConf
			$wgConf->settings = [
				...$wgConf->settings,
				...self::getManageWikiConfigCache()
			];

			self::$activeExtensions ??= self::getActiveExtensions( useConfigCache: false );
			$globals = self::getConfigForCaching();

			$confCacheObject = [
				'mtime' => $confActualMtime,
				'globals' => $globals,
				'extensions' => self::$activeExtensions,
			];

			$minTime = $confActualMtime + (int)ini_get( 'opcache.revalidate_freq' );
			if ( time() > $minTime ) {
				self::writeToCache( $confCacheFileName, $confCacheObject );
			}
		}

		return $globals;
	}

	public static function getConfigForCaching(): array {
		global $wgDBname, $wgConf;

		$wikiTags = [];

		$realm = self::getRealm( $wgDBname );
		if ( $realm !== 'default' ) {
			$wikiTags[] = $realm;
		}

		static $cacheArray = null;
		$cacheArray ??= self::getCacheArray();

		$wikiTags[] = self::getMediaWikiVersion();
		foreach ( $cacheArray['states'] ?? [] as $state => $value ) {
			if ( $value !== 'exempt' && (bool)$value ) {
				$wikiTags[] = $state;
			}
		}

		self::$activeExtensions ??= self::getActiveExtensions();

		$wikiTags = [
			...preg_filter( '/^/', 'ext-', str_replace( ' ', '', self::$activeExtensions ) ),
			...$wikiTags,
		];

		[ $site, $lang ] = $wgConf->siteFromDB( $wgDBname );
		$dbSuffix = self::getCurrentSuffix();

		$confParams = [
			'lang' => $lang,
			'site' => $site,
		];

		return $wgConf->getAll( $wgDBname, $dbSuffix, $confParams, $wikiTags );
	}

	public static function writeToCache( string $cacheShard, array $configObject ): void {
		@mkdir( self::CACHE_DIRECTORY );
		$tmpFile = tempnam( self::CACHE_DIRECTORY, $cacheShard );
		if ( $tmpFile !== false ) {
			$contents = StaticArrayWriter::write( $configObject, 'Automatically generated by MirahezeFunctions' );
			if ( file_put_contents( $tmpFile, $contents ) ) {
				$targetFile = self::CACHE_DIRECTORY . '/' . $cacheShard;
				if ( rename( $tmpFile, $targetFile ) ) {
					opcache_invalidate( $targetFile, true );
					return;
				}
			}

			unlink( $tmpFile );
		}
	}

	public static function readFromCache(
		string $confCacheFile,
		string $type,
		int $confActualMtime
	): ?array {
		$cacheRecord = @include $confCacheFile;
		if ( $cacheRecord === false ) {
			return null;
		}

		if ( ( $cacheRecord['mtime'] ?? null ) === $confActualMtime ) {
			return $cacheRecord[$type] ?? null;
		}

		return null;
	}

	public static function getManageWikiConfigCache(): array {
		static $cacheArray = null;
		$cacheArray ??= self::getCacheArray();
		if ( $cacheArray === [] ) {
			return [];
		}

		$settings = [];

		// Core language code
		$settings['wgLanguageCode']['default'] = $cacheArray['core']['wgLanguageCode'] ?? 'en';

		// States
		$states = $cacheArray['states'] ?? [];
		$settings['cwPrivate']['default'] = (bool)( $states['private'] ?? false );
		$settings['cwClosed']['default'] = (bool)( $states['closed'] ?? false );
		$settings['cwLocked']['default'] = (bool)( $states['locked'] ?? false );
		$settings['cwDeleted']['default'] = (bool)( $states['deleted'] ?? false );
		$settings['cwInactive']['default'] = $states['inactive'] === 'exempt' ? 'exempt' : (bool)( $states['inactive'] ?? false );
		$settings['cwExperimental']['default'] = (bool)( $states['experimental'] ?? false );

		// Config settings
		foreach ( $cacheArray['settings'] ?? [] as $var => $val ) {
			$settings[$var]['default'] = $val;
		}

		// Namespaces
		foreach ( $cacheArray['namespaces'] ?? [] as $name => $ns ) {
			$id = (int)$ns['id'];
			$settings['wgNamespacesToBeSearchedDefault']['default'][$id] = $ns['searchable'];
			$settings['wgNamespacesWithSubpages']['default'][$id] = $ns['subpages'];
			$settings['wgNamespaceContentModels']['default'][$id] = $ns['contentmodel'];

			if ( $ns['content'] ) {
				$settings['wgContentNamespaces']['default'][] = $id;
			}

			if ( $ns['protection'] ) {
				$settings['wgNamespaceProtection']['default'][$id] = [ $ns['protection'] ];
			}

			foreach ( (array)$ns['aliases'] as $alias ) {
				$settings['wgNamespaceAliases']['default'][$alias] = $id;
			}

			if ( $id === NS_PROJECT ) {
				$settings['wgMetaNamespace']['default'] = $name;
			} elseif ( $id === NS_PROJECT_TALK ) {
				$settings['wgMetaNamespaceTalk']['default'] = $name;
			} else {
				$settings['wgExtraNamespaces']['default'][$id] = $name;
			}
		}

		// Permissions
		foreach ( $cacheArray['permissions'] ?? [] as $group => $perm ) {
			$settings['wgGroupPermissions']['default'][$group] ??= [];
			foreach ( (array)$perm['permissions'] as $right ) {
				$settings['wgGroupPermissions']['default'][$group][$right] = true;
			}

			foreach ( (array)$perm['addgroups'] as $name ) {
				$settings['wgAddGroups']['default'][$group][] = $name;
			}

			foreach ( (array)$perm['removegroups'] as $name ) {
				$settings['wgRemoveGroups']['default'][$group][] = $name;
			}

			foreach ( (array)$perm['addself'] as $name ) {
				$settings['wgGroupsAddToSelf']['default'][$group][] = $name;
			}

			foreach ( (array)$perm['removeself'] as $name ) {
				$settings['wgGroupsRemoveFromSelf']['default'][$group][] = $name;
			}

			$autopromote = (array)$perm['autopromote'];
			// Temporary.
			$blockedId = array_search( APCOND_BLOCKED, $autopromote, true );
			if ( $blockedId !== false ) {
				unset( $autopromote[$blockedId] );
			}

			if ( $autopromote !== [] ) {
				$onceId = array_search( 'once', $autopromote, true );
				if ( $onceId !== false ) {
					unset( $autopromote[$onceId] );
					$promoteVar = 'wgAutopromoteOnce';
				} else {
					$promoteVar = 'wgAutopromote';
				}

				$settings[$promoteVar]['default'][$group] = $autopromote;
			}
		}

		return $settings;
	}

	public function getSettingValue( string $setting, string $wiki = 'default' ): mixed {
		global $wgConf;

		static $cacheArray = null;
		$cacheArray ??= self::getCacheArray();

		return $cacheArray['settings'][$setting] ?? $wgConf->get( $setting, $wiki );
	}

	public static function getActiveExtensions( bool $useConfigCache = true ): array {
		global $wgDBname, $wgManageWikiExtensions;

		$confCacheFileName = "config-$wgDBname.php";

		// To-Do: merge ManageWiki cache with main config cache,
		// to automatically update when ManageWiki is updated
		$confActualMtime = max(
			filemtime( __DIR__ . '/../LocalSettings.php' ),
			filemtime( __DIR__ . '/../ManageWikiExtensions.php' ),
			filemtime( MW_INSTALL_PATH . '/includes/Defines.php' ),
			@filemtime( self::CACHE_DIRECTORY . "/$wgDBname.php" )
		);

		static $extensions = null;
		if ( $useConfigCache ) {
			$extensions ??= self::readFromCache(
				self::CACHE_DIRECTORY . "/$confCacheFileName",
				'extensions', $confActualMtime
			);
		}

		if ( $extensions ) {
			return $extensions;
		}

		static $cacheArray = null;
		$cacheArray ??= self::getCacheArray();
		if ( $cacheArray === [] ) {
			return [];
		}

		$allExtensions = array_filter( array_combine(
			array_column( $wgManageWikiExtensions, 'name' ),
			array_keys( $wgManageWikiExtensions )
		) );

		$enabledExtensions = array_keys(
			array_diff( $allExtensions, array_keys( static::$disabledExtensions ) )
		);

		return array_values( array_intersect(
			$cacheArray['extensions'] ?? [],
			$enabledExtensions
		) );
	}

	public static function handleDisabledExtensions(): void {
		global $wgManageWikiExtensions;
		foreach ( static::$disabledExtensions as $name => $reason ) {
			$wgManageWikiExtensions[$name]['help'] = '<b>Note</b>: This extension has been globally disabled. The following reason was given: ' . $reason;
			$wgManageWikiExtensions[$name]['requires'] = [
				'permissions' => [ 'managewiki-restricted' ],
			];
		}
	}

	public function isExtensionActive( string $extension ): bool {
		self::$activeExtensions ??= self::getActiveExtensions();
		return in_array( $extension, self::$activeExtensions, true );
	}

	public function isAnyOfExtensionsActive( string ...$extensions ): bool {
		self::$activeExtensions ??= self::getActiveExtensions();
		return array_any(
			$extensions,
			static fn ( string $ext ): bool => in_array( $ext, self::$activeExtensions, true )
		);
	}

	public function isAllOfExtensionsActive( string ...$extensions ): bool {
		self::$activeExtensions ??= self::getActiveExtensions();
		return array_all(
			$extensions,
			static fn ( string $ext ): bool => in_array( $ext, self::$activeExtensions, true )
		);
	}

	public function loadExtensions(): void {
		global $wgDBname;

		$cacheData = @include self::CACHE_DIRECTORY . "/$wgDBname.php";
		if ( $cacheData === false || $cacheData === [] ) {
			global $wgConf;
			if ( self::getRealm( $wgDBname ) !== 'default' ) {
				$wgConf->siteParamsCallback = static fn (): array => [
					'suffix' => null,
					'lang' => 'en',
					'tags' => [ self::getRealm() ],
					'params' => [],
				];
			}

			return;
		}

		$listFile = self::CACHE_DIRECTORY . '/' . $this->version . '/extension-list.php';
		$list = @include $listFile;
		if ( $list === false ) {
			$versionDir = self::CACHE_DIRECTORY . '/' . $this->version;
			if ( !is_dir( $versionDir ) ) {
				// Create directory since it doesn't exist
				mkdir( $versionDir, recursive: true );
			}

			$extensions = glob( self::MEDIAWIKI_DIRECTORY . $this->version . '/extensions/*/extension*.json' );
			$skins = glob( self::MEDIAWIKI_DIRECTORY . $this->version . '/skins/*/skin.json' );
			$queue = array_fill_keys( array_merge( $extensions, $skins ), true );

			$processor = new ExtensionProcessor();
			foreach ( $queue as $path => $_ ) {
				$processor->extractInfoFromFile( $path );
			}

			$data = $processor->getExtractedInfo();
			$list = array_column( $data['credits'], 'path', 'name' );

			$contents = StaticArrayWriter::write( $list, 'Auto-generated extension list cache.' );
			file_put_contents( $listFile, $contents, LOCK_EX );
		}

		self::handleDisabledExtensions();
		self::$activeExtensions ??= self::getActiveExtensions();
		foreach ( self::$activeExtensions as $name ) {
			$path = $list[$name] ?? null;
			if ( $path && pathinfo( $path, PATHINFO_EXTENSION ) === 'json' ) {
				ExtensionRegistry::getInstance()->queue( $path );
			}
		}

		$this->loadFallbackContentHandlers();
	}

	private function loadFallbackContentHandlers(): void {
		global $wgManageWikiExtensions, $wgContentHandlers;

		foreach ( $wgManageWikiExtensions as $_ => $extData ) {
			if ( isset( $extData['contentModels'] ) && !$this->isExtensionActive( $extData['name'] ) ) {
				foreach ( $extData['contentModels'] as $contentModel ) {
					$wgContentHandlers[$contentModel] = 'FallbackContentHandler';
				}
			}
		}
	}

	private static function getDatabaseConnection( string $databaseName ): IReadableDatabase {
		return MediaWikiServices::getInstance()->getConnectionProvider()
			->getReplicaDatabase( $databaseName );
	}

	/**
	 * RequestCustomDomain checks these with Cloudflare.
	 *
	 * @return array<string, bool> Whether each custom domain works. New ones are not in here.
	 */
	private static function getCustomDomainStatuses( string $centralDatabase ): array {
		$dbr = self::getDatabaseConnection( $centralDatabase );
		if ( !$dbr->tableExists( 'customdomain_domains', __METHOD__ ) ) {
			return [];
		}

		$domains = $dbr->newSelectQueryBuilder()
			->select( [ 'domain_hostname', 'domain_status' ] )
			->from( 'customdomain_domains' )
			->where( [
				'domain_status' => [ 'active', 'broken', 'missing' ],
				'domain_usage' => 'wiki',
			] )
			->caller( __METHOD__ )
			->fetchResultSet();

		$statuses = [];
		foreach ( $domains as $domain ) {
			$statuses["https://{$domain->domain_hostname}"] = $domain->domain_status === 'active';
		}

		return $statuses;
	}

	private static function generateDatabaseLists( string $globalDatabase ): array {
		$dbr = self::getDatabaseConnection( $globalDatabase );
		$allWikis = $dbr->newSelectQueryBuilder()
			->table( 'cw_wikis' )
			->fields( [
				'wiki_dbcluster',
				'wiki_dbname',
				'wiki_url',
				'wiki_sitename',
				'wiki_deleted',
				'wiki_closed',
				'wiki_inactive',
				'wiki_private',
				'wiki_extra',
			] )
			->orderBy( 'wiki_dbname' )
			->caller( __METHOD__ )
			->fetchResultSet();

		// Prepare output arrays
		$activeList = $closedList = $combiList = $deletedList = [];
		$inactiveList = $publicList = $privateList = [];

		// Prepopulate versions array
		$defaultMWVersion = self::MEDIAWIKI_VERSIONS[self::getDefaultMediaWikiVersion()];
		$versions = array_fill_keys( self::MEDIAWIKI_VERSIONS, [] );

		$realm = self::getRealm();
		$domainStatuses = self::getCustomDomainStatuses( self::CENTRAL_DATABASE[$realm] );

		foreach ( $allWikis as $wiki ) {
			// Reduce repeated property lookups
			$db = $wiki->wiki_dbname;
			$cluster = $wiki->wiki_dbcluster;
			$sitename = $wiki->wiki_sitename;
			$deleted = (int)$wiki->wiki_deleted;
			$closed = (int)$wiki->wiki_closed;
			$inactive = (int)$wiki->wiki_inactive;
			$private = (int)$wiki->wiki_private;
			$url = $wiki->wiki_url;
			$extra = $wiki->wiki_extra;

			// Reuse base array
			$base = [ 's' => $sitename, 'c' => $cluster ];

			// Always set public/private
			if ( $private === 1 ) {
				$privateList[$db] = $base;
			} else {
				$publicList[$db] = $base;
			}

			// Deleted wikis
			if ( $deleted === 1 ) {
				$deletedList[$db] = $base;
				// Skip active/closed/inactive/combi for deleted
				continue;
			}

			// Active wikis
			if ( $closed === 0 && $inactive === 0 ) {
				$activeList[$db] = $base;
			}

			// Closed/inactive lists
			if ( $closed === 1 ) {
				$closedList[$db] = $base;
			}
			if ( $inactive === 1 ) {
				$inactiveList[$db] = $base;
			}

			// JSON decoding only when needed
			$extraData = $extra ? json_decode( $extra, true ) : [];

			// Use null coalescing + fallback pattern
			$primaryDomain = ( $extraData['primary-domain'] ?? null )
				?: self::DEFAULT_SERVER[self::getRealm( $db )];

			$wikiVersion = ( $extraData['mediawiki-version'] ?? null )
				?: $defaultMWVersion;

			// Build combined list
			$combi = $base + [
				'd' => $primaryDomain,
				'v' => $wikiVersion,
			];

			if ( $url !== null && isset( $domainStatuses[$url] ) ) {
				$combi['w'] = $domainStatuses[$url];
			}

			$url ??= self::getServerForWiki( $realm, $db, $primaryDomain );
			if ( $url !== null ) {
				$combi['u'] = $url;
			}

			$combiList[$db] = $combi;

			// Add to versions list
			if ( isset( $versions[$wikiVersion] ) ) {
				$versions[$wikiVersion][$db] = $combi;
			}
		}

		return [
			'active' => $activeList,
			'closed' => $closedList,
			'databases' => $combiList,
			'deleted' => $deletedList,
			'inactive' => $inactiveList,
			'public' => $publicList,
			'private' => $privateList,
			'versions' => $versions,
		];
	}

	public static function onGenerateDatabaseLists( array &$databaseLists ): void {
		$isBeta = php_uname( 'n' ) === self::BETA_HOSTNAME;
		$databases = self::generateDatabaseLists(
			self::GLOBAL_DATABASE[ $isBeta ? 'beta' : 'default' ]
		);

		$databaseLists = [
			'active' => $databases['active'],
			'closed' => $databases['closed'],
			'databases' => $databases['databases'],
			'deleted' => $databases['deleted'],
			'inactive' => $databases['inactive'],
			'public' => $databases['public'],
			'private' => $databases['private'],
		];

		foreach ( self::MEDIAWIKI_VERSIONS as $name => $version ) {
			$databaseLists += [
				"$name-wikis" => $databases['versions'][$version],
			];
		}
	}

	public static function onManageWikiCoreAddFormFields(
		IContextSource $context,
		ModuleFactory $moduleFactory,
		string $dbname,
		bool $ceMW,
		array &$formDescriptor
	): void {
		$mwVersion = self::getMediaWikiVersion( $dbname );
		$versions = array_unique( array_filter(
			self::MEDIAWIKI_VERSIONS,
			static fn ( string $version ): bool => $mwVersion === $version ||
				is_dir( self::MEDIAWIKI_DIRECTORY . $version )
		) );

		asort( $versions );

		$formDescriptor['primary-domain'] = [
			'label-message' => 'miraheze-label-managewiki-primary-domain',
			'type' => 'select',
			'options' => array_combine( self::ALLOWED_DOMAINS[self::getRealm( $dbname )], self::ALLOWED_DOMAINS[self::getRealm( $dbname )] ),
			'default' => self::getPrimaryDomain( $dbname ),
			'disabled' => !$context->getAuthority()->isAllowed( 'managewiki-restricted' ),
			'cssclass' => 'ext-managewiki-infuse',
			'section' => 'main',
		];

		$mwSettings = $moduleFactory->settings( $dbname );
		$setList = $mwSettings->listAll();
		$formDescriptor['article-path'] = [
			'label-message' => 'miraheze-label-managewiki-article-path',
			'type' => 'select',
			'options-messages' => [
				'miraheze-label-managewiki-article-path-wiki' => '/wiki/$1',
				'miraheze-label-managewiki-article-path-root' => '/$1',
			],
			'default' => $setList['wgArticlePath'] ?? '/wiki/$1',
			'disabled' => !$context->getAuthority()->isAllowed( 'managewiki-restricted' ),
			'cssclass' => 'ext-managewiki-infuse',
			'section' => 'main',
		];

		$formDescriptor['mainpage-is-domain-root'] = [
			'label-message' => 'miraheze-label-managewiki-mainpage-is-domain-root',
			'type' => 'check',
			'default' => $setList['wgMainPageIsDomainRoot'] ?? false,
			'disabled' => !$context->getAuthority()->isAllowed( 'managewiki-restricted' ),
			'cssclass' => 'ext-managewiki-infuse',
			'section' => 'main',
		];

		$formDescriptor['mediawiki-version'] = [
			'label-message' => 'miraheze-label-managewiki-mediawiki-version',
			'type' => 'select',
			'options' => array_combine( $versions, $versions ),
			'default' => $mwVersion,
			'disabled' => !$context->getAuthority()->isAllowed( 'managewiki-restricted' ),
			'cssclass' => 'ext-managewiki-infuse',
			'section' => 'main',
		];
	}

	public static function onManageWikiCoreFormSubmission(
		IContextSource $context,
		ModuleFactory $moduleFactory,
		string $dbname,
		array $formData
	): void {
		$version = self::getMediaWikiVersion( $dbname );
		$mediawikiVersion = $formData['mediawiki-version'] ?? $version;
		$mwCore = $moduleFactory->core( $dbname );
		if ( $mediawikiVersion !== $version && is_dir( self::MEDIAWIKI_DIRECTORY . $mediawikiVersion ) ) {
			$mwCore->setExtraFieldData(
				'mediawiki-version', $mediawikiVersion, default: $version
			);
		}

		$domain = self::getPrimaryDomain( $dbname );
		$primaryDomain = $formData['primary-domain'] ?? $domain;
		if ( $primaryDomain !== $domain ) {
			$mwCore->setExtraFieldData(
				'primary-domain', $primaryDomain, default: $domain
			);

			// Which of these redirects to the other has changed.
			$suffix = self::getRealm( $dbname ) === 'default' ? 'wiki' : 'wikibeta';
			$subdomain = self::getSubdomain( $dbname, $suffix );
			$urls = [];
			foreach ( [ $domain, $primaryDomain ] as $name ) {
				foreach ( [ '/', '/wiki', '/wiki/' ] as $path ) {
					$urls[] = "https://$subdomain.$name$path";
				}
			}

			$jobQueueGroupFactory = MediaWikiServices::getInstance()->getJobQueueGroupFactory();
			$jobQueueGroupFactory->makeJobQueueGroup( $dbname )->push( new CdnPurgeJob( [ 'urls' => $urls ] ) );
		}

		$mwSettings = $moduleFactory->settings( $dbname );
		$articlePath = $mwSettings->list( 'wgArticlePath' ) ?? '/wiki/$1';
		if ( $formData['article-path'] !== $articlePath ) {
			$mwSettings->modify( [ 'wgArticlePath' => $formData['article-path'] ], default: '/wiki/$1' );
			$mwSettings->commit();

			$mwCore->trackChange( 'article-path', $articlePath, $formData['article-path'] );

			$server = self::getServer();
			$jobQueueGroupFactory = MediaWikiServices::getInstance()->getJobQueueGroupFactory();
			$jobQueueGroupFactory->makeJobQueueGroup( $dbname )->push(
				new CdnPurgeJob( [
					'urls' => [
						$server . '/wiki/',
						$server . '/wiki',
						$server . '/',
						$server,
					],
				] )
			);
		}

		$mainPageIsDomainRoot = $mwSettings->list( 'wgMainPageIsDomainRoot' ) ?? false;
		if ( $formData['mainpage-is-domain-root'] !== $mainPageIsDomainRoot ) {
			$mwSettings->modify( [ 'wgMainPageIsDomainRoot' => $formData['mainpage-is-domain-root'] ], default: false );
			$mwSettings->commit();

			$mwCore->trackChange( 'mainpage-is-domain-root',
				$mainPageIsDomainRoot,
				$formData['mainpage-is-domain-root']
			);
		}
	}

	public static function onMediaWikiServices(): void {
		if ( !isset( $GLOBALS['globals'] ) || !is_array( $GLOBALS['globals'] ) ) {
			return;
		}

		$settings = $GLOBALS['wgConf']->settings;
		foreach ( $GLOBALS['globals'] as $global => $value ) {
			if (
				!isset( $settings["+$global"] ) &&
				$global !== 'wgArticlePath' &&
				$global !== 'wgServer' &&
				$global !== 'wgManageWikiPermissionsAdditionalRights'
			) {
				$GLOBALS[$global] = $value;
			}
		}

		// Don't need a global here
		unset( $GLOBALS['globals'] );
	}
}
