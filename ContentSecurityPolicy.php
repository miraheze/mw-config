<?php

// Keep this at a bare minimum because we don't need to use MW's default configurations
$wgCSPHeader = [
	'useNonces' => false,
];

/**
 * Domains that are essential to the operation of the farm and are therefore
 * always present in the CSP of every wiki. Cannot be removed via ManageWiki.
 */
$wgMirahezeMagicCSPHeaderEssential = [
	'default-src' => [
		"'self'",
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
	],
	'script-src' => [
		'blob:',
		"'self'",
		"'unsafe-inline'",
		"'unsafe-eval'",
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
		'hcaptcha.com',
		'*.hcaptcha.com',
	],
	'style-src' => [
		"'self'",
		'data:',
		"'unsafe-inline'",
		'miraheze.org',
		'wikitide.org',
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
		'hcaptcha.com',
		'*.hcaptcha.com',
	],
	'img-src' => [
		'blob:',
		"'self'",
		'data:',
		'miraheze.org',
		'wikitide.org',
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
	],
	'font-src' => [
		"'self'",
		'data:',
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
	],
	'media-src' => [
		"'self'",
		'blob:',
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
	],
	'frame-src' => [
		"'self'",
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
		'hcaptcha.com',
		'*.hcaptcha.com',
	],
	'connect-src' => [
		"'self'",
		'blob:',
		'*.miraheze.org',
		'*.wikitide.org',
		'*.wikitide.net',
		'hcaptcha.com',
		'*.hcaptcha.com',
	],
];

/**
 * Third party services a wiki can allow content from.
 *
 * The key must be stable. The label and directive URLs are shown on ManageWiki.
 */
$wgMirahezeMagicCSPServices = [
	'adobe-fonts' => [
		'label' => 'Adobe Fonts',
		'sources' => [
			'style-src' => [
				'use.typekit.net',
			],
			'font-src' => [
				'use.typekit.net',
			],
		],
	],
	'apple-music' => [
		'label' => 'Apple Music',
		'sources' => [
			'frame-src' => [
				'music.apple.com',
				'embed.music.apple.com',
			],
		],
	],
	'bandcamp' => [
		'label' => 'Bandcamp',
		'sources' => [
			'script-src' => [
				'bandcamp.com',
			],
			'media-src' => [
				'bandcamp.com',
			],
			'frame-src' => [
				'bandcamp.com',
			],
		],
	],
	'bing' => [
		'label' => 'Bing',
		'sources' => [
			'frame-src' => [
				'www.bing.com',
			],
		],
	],
	'blender' => [
		'label' => 'Blender',
		'sources' => [
			'img-src' => [
				'docs.blender.org',
			],
		],
	],
	'bootstrapcdn' => [
		'label' => 'Bootstrap',
		'sources' => [
			'img-src' => [
				'maxcdn.bootstrapcdn.com',
			],
		],
	],
	'cloudflare' => [
		'label' => 'Cloudflare',
		'sources' => [
			'script-src' => [
				'ajax.cloudflare.com',
				'cdnjs.cloudflare.com',
			],
			'style-src' => [
				'cdnjs.cloudflare.com',
			],
			'font-src' => [
				'cdnjs.cloudflare.com',
			],
			'connect-src' => [
				'1.1.1.1',
			],
		],
	],
	'cloudflare-turnstile' => [
		'label' => 'Cloudflare Turnstile',
		'sources' => [
			'script-src' => [
				'challenges.cloudflare.com',
			],
			'frame-src' => [
				'challenges.cloudflare.com',
			],
		],
	],
	'creative-commons' => [
		'label' => 'Creative Commons',
		'sources' => [
			'img-src' => [
				'mirrors.creativecommons.org',
			],
		],
	],
	'discord' => [
		'label' => 'Discord',
		'sources' => [
			'img-src' => [
				'cdn.discordapp.com',
				'discordapp.com',
			],
			'frame-src' => [
				'discord.com',
				'discordapp.com',
			],
			'connect-src' => [
				'discord.com',
				'discordapp.com',
			],
		],
	],
	'dropbox' => [
		'label' => 'Dropbox',
		'sources' => [
			'img-src' => [
				'*.dropboxstatic.com',
			],
		],
	],
	'facebook' => [
		'label' => 'Facebook',
		'sources' => [
			'img-src' => [
				'*.fbcdn.net',
			],
		],
	],
	'fastly' => [
		'label' => 'Fastly',
		'sources' => [
			'img-src' => [
				'*.fastly.net',
			],
		],
	],
	'font-awesome' => [
		'label' => 'Font Awesome',
		'sources' => [
			'img-src' => [
				'*.fontawesome.com',
			],
		],
	],
	'geogebra' => [
		'label' => 'GeoGebra',
		'sources' => [
			'img-src' => [
				'cdn.geogebra.org',
			],
		],
	],
	'gnu' => [
		'label' => 'GNU',
		'sources' => [
			'img-src' => [
				'www.gnu.org',
			],
		],
	],
	'gofundme' => [
		'label' => 'GoFundMe',
		'sources' => [
			'frame-src' => [
				'www.gofundme.com',
			],
		],
	],
	'google' => [
		'label' => 'Google',
		'sources' => [
			'script-src' => [
				'www.google.com',
				'www.gstatic.com',
				'apis.google.com',
			],
			'style-src' => [
				'www.gstatic.com',
			],
			'img-src' => [
				'maps.google.com',
				'www.gstatic.com',
				'*.googleusercontent.com',
				'storage.googleapis.com',
			],
			'media-src' => [
				'apis.google.com',
			],
			'frame-src' => [
				'www.google.com',
				'docs.google.com',
				'apis.google.com',
				'calendar.google.com',
				'drive.google.com',
			],
			'connect-src' => [
				'storage.googleapis.com',
				'translate.googleapis.com',
				'maps.googleapis.com',
			],
		],
	],
	'google-fonts' => [
		'label' => 'Google Fonts',
		'sources' => [
			'style-src' => [
				'fonts.googleapis.com',
			],
			'font-src' => [
				'fonts.googleapis.com',
				'fonts.gstatic.com',
			],
		],
	],
	'imgbb' => [
		'label' => 'ImgBB',
		'sources' => [
			'img-src' => [
				'imgbb.com',
				'*.imgbb.com',
				'simgbb.com',
				'*.simgbb.com',
				'ibb.co',
				'*.ibb.co',
			],
		],
	],
	'imgbox' => [
		'label' => 'imgbox',
		'sources' => [
			'img-src' => [
				'*.imgbox.com',
			],
		],
	],
	'imgur' => [
		'label' => 'Imgur',
		'sources' => [
			'img-src' => [
				'i.imgur.com',
			],
		],
	],
	'instatus' => [
		'label' => 'Instatus',
		'sources' => [
			'frame-src' => [
				'*.instatus.com',
			],
			'connect-src' => [
				'*.instatus.com',
			],
		],
	],
	'internet-archive' => [
		'label' => 'Internet Archive',
		'sources' => [
			'frame-src' => [
				'archive.org',
			],
		],
	],
	'jsdelivr' => [
		'label' => 'jsDelivr',
		'sources' => [
			'script-src' => [
				'cdn.jsdelivr.net',
				'fastly.jsdelivr.net',
			],
			'style-src' => [
				'cdn.jsdelivr.net',
				'fastly.jsdelivr.net',
			],
			'img-src' => [
				'cdn.jsdelivr.net',
			],
			'font-src' => [
				'cdn.jsdelivr.net',
				'fastly.jsdelivr.net',
			],
			'media-src' => [
				'cdn.jsdelivr.net',
			],
			'connect-src' => [
				'cdn.jsdelivr.net',
				'fastly.jsdelivr.net',
			],
		],
	],
	'libera-chat' => [
		'label' => 'Libera Chat',
		'sources' => [
			'frame-src' => [
				'web.libera.chat',
			],
		],
	],
	'lucid' => [
		'label' => 'Lucid Chart',
		'sources' => [
			'frame-src' => [
				'lucid.app',
			],
		],
	],
	'minecraft-wiki' => [
		'label' => 'Minecraft Wiki',
		'sources' => [
			'img-src' => [
				'minecraft.wiki',
			],
		],
	],
	'minotar' => [
		'label' => 'Minotar',
		'sources' => [
			'img-src' => [
				'minotar.net',
			],
		],
	],
	'mc-heads' => [
		'label' => 'MC Heads',
		'sources' => [
			'img-src' => [
				'mc-heads.net',
			],
		],
	],
	'mozilla' => [
		'label' => 'Mozilla',
		'sources' => [
			'img-src' => [
				'mozilla.org',
				'*.mozilla.org',
			],
			'font-src' => [
				'mozilla.org',
				'*.mozilla.org',
			],
		],
	],
	'newspapers-com' => [
		'label' => 'newspapers.com',
		'sources' => [
			'img-src' => [
				'img.newspapers.com',
			],
		],
	],
	'niconico' => [
		'label' => 'Niconico',
		'sources' => [
			'media-src' => [
				'embed.nicovideo.jp',
			],
			'frame-src' => [
				'embed.nicovideo.jp',
			],
		],
	],
	'onlinewebfonts' => [
		'label' => 'OnlineWebFonts',
		'sources' => [
			'img-src' => [
				'db.onlinewebfonts.com',
			],
			'font-src' => [
				'db.onlinewebfonts.com',
			],
		],
	],
	'openlayers' => [
		'label' => 'OpenLayers',
		'sources' => [
			'script-src' => [
				'openlayers.org',
			],
			'img-src' => [
				'openlayers.org',
			],
		],
	],
	'openstreetmap' => [
		'label' => 'OpenStreetMap',
		'sources' => [
			'img-src' => [
				'tile.openstreetmap.org',
				'*.tile.openstreetmap.org',
			],
		],
	],
	'pixabay' => [
		'label' => 'Pixabay',
		'sources' => [
			'img-src' => [
				'cdn.pixabay.com',
			],
		],
	],
	'postimage' => [
		'label' => 'PostImage',
		'sources' => [
			'img-src' => [
				'postimages.org',
				'*.postimages.org',
				'postimgs.org',
				'*.postimgs.org',
				'postimg.cc',
				'*.postimg.cc',
			],
		],
	],
	'reddit' => [
		'label' => 'Reddit',
		'sources' => [
			'img-src' => [
				'*.redd.it',
				'*.redditmedia.com',
			],
		],
	],
	'roblox' => [
		'label' => 'Roblox',
		'sources' => [
			// Extension:RobloxAPI needs this for profile pictures.
			'img-src' => [
				'*.rbxcdn.com',
			],
			'connect-src' => [
				'games.roblox.com',
				'economy.roblox.com',
			],
		],
	],
	'scratch' => [
		'label' => 'Scratch',
		'sources' => [
			'frame-src' => [
				'scratch.mit.edu',
			],
		],
	],
	'snap' => [
		'label' => 'Snap!',
		'sources' => [
			'frame-src' => [
				'snap.berkeley.edu',
			],
		],
	],
	'soundcloud' => [
		'label' => 'SoundCloud',
		'sources' => [
			'frame-src' => [
				'w.soundcloud.com',
			],
		],
	],
	'spotify' => [
		'label' => 'Spotify',
		'sources' => [
			'frame-src' => [
				'open.spotify.com',
			],
			'img-src' => [
				'*.spotifycdn.com',
			],
			'connect-src' => [
				'open.spotify.com',
			],
		],
	],
	'steam' => [
		'label' => 'Steam',
		'sources' => [
			'frame-src' => [
				'video.fastly.steamstatic.com',
				'shared.fastly.steamstatic.com',
			],
			'connect-src' => [
				'api.steampowered.com',
			],
		],
	],
	'tally' => [
		'label' => 'Tally',
		'sources' => [
			'script-src' => [
				'tally.so',
			],
			'frame-src' => [
				'tally.so',
			],
		],
	],
	'the-movie-database' => [
		'label' => 'The Movie Database',
		'sources' => [
			'img-src' => [
				'image.tmdb.org',
			],
		],
	],
	'twitch' => [
		'label' => 'Twitch',
		'sources' => [
			'media-src' => [
				'player.twitch.tv',
				'clips.twitch.tv',
			],
			'frame-src' => [
				'player.twitch.tv',
				'clips.twitch.tv',
			],
		],
	],
	'twitter' => [
		'label' => 'Twitter',
		'sources' => [
			'script-src' => [
				'platform.twitter.com',
				'cdn.syndication.twimg.com',
			],
			'style-src' => [
				'platform.twitter.com',
				'ton.twimg.com',
			],
			'img-src' => [
				'*.twimg.com',
				'platform.twitter.com',
				'syndication.twitter.com',
			],
			'frame-src' => [
				'platform.twitter.com',
				'syndication.twitter.com',
			],
		],
	],
	'vimeo' => [
		'label' => 'Vimeo',
		'sources' => [
			'media-src' => [
				'player.vimeo.com',
			],
			'frame-src' => [
				'player.vimeo.com',
			],
		],
	],
	'wikimedia-base' => [
		'label' => 'Wikimedia (minimal set of wikis)',
		'sources' => [
			'script-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'mediawiki.org',
				'*.mediawiki.org',
				'tools-static.wmflabs.org',
			],
			'style-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'mediawiki.org',
				'*.mediawiki.org',
				'tools-static.wmflabs.org',
			],
			'img-src' => [
				'wikimedia.org',
				'upload.wikimedia.org',
				'thumb.wikimedia.org',
			],
			'font-src' => [
				'upload.wikimedia.org',
			],
			'media-src' => [
				'upload.wikimedia.org',
			],
			'connect-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'www.mediawiki.org',
			],
		],
	],
	'wikimedia-full' => [
		'label' => 'Wikimedia (all wikis)',
		'sources' => [
			'script-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'*.wikibooks.org',
				'*.wiktionary.org',
				'*.wikiquote.org',
				'*.wikisource.org',
				'*.wikiversity.org',
				'*.wikinews.org',
				'*.wikivoyage.org',
				'mediawiki.org',
				'*.mediawiki.org',
				'wikidata.org',
				'tools-static.wmflabs.org',
			],
			'style-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'*.wikibooks.org',
				'*.wiktionary.org',
				'*.wikiquote.org',
				'*.wikisource.org',
				'*.wikiversity.org',
				'*.wikinews.org',
				'*.wikivoyage.org',
				'mediawiki.org',
				'*.mediawiki.org',
				'wikidata.org',
				'tools-static.wmflabs.org',
			],
			'img-src' => [
				'wikimedia.org',
				'upload.wikimedia.org',
				'thumb.wikimedia.org',
			],
			'font-src' => [
				'upload.wikimedia.org',
			],
			'media-src' => [
				'upload.wikimedia.org',
			],
			'frame-src' => [
				'query.wikidata.org',
			],
			'connect-src' => [
				'*.wikimedia.org',
				'*.wikipedia.org',
				'*.wikinews.org',
				'*.wiktionary.org',
				'www.mediawiki.org',
				'www.wikidata.org',
			],
		],
	],
	'youtube' => [
		'label' => 'YouTube',
		'sources' => [
			'script-src' => [
				'www.youtube.com',
			],
			'img-src' => [
				'i.ytimg.com',
				'img.youtube.com',
			],
			'media-src' => [
				'*.youtube.com',
				'*.youtube-nocookie.com',
			],
			'frame-src' => [
				'www.youtube.com',
				'*.youtube-nocookie.com',
			],
			'connect-src' => [
				'*.youtube-nocookie.com',
			],
		],
	],
];

/**
 * Services that an extension cannot work without.
 */
$wgMirahezeMagicCSPHeaderExtensionServices = [
	'EmbedSpotify' => [
		'spotify',
	],
	// We don't know which sites a wiki wants to embed videos from, so only enable YouTube and IA
	// The rest can be enabled manually on ManageWiki
	'EmbedVideo' => [
		'internet-archive',
		'youtube',
	],
	'GeoGebra' => [
		'geogebra',
	],
	'GoogleDocs4MW' => [
		'google',
	],
	'GoogleForms' => [
		'google',
	],
	'Kartographer' => [
		'openstreetmap',
	],
	'Maps' => [
		'openstreetmap',
		// Google Maps is blocked by the current CSP
	],
	// For image embeds. connect-src not required for the extension.
	'RobloxAPI' => [
		'roblox',
	],
	'Snap! Project Embed' => [
		'snap',
	],
	'WebChat' => [
		'libera-chat',
	],
];

/**
 * Services enabled by default on new wikis that never touched ManageWiki settings.
 */
$wgMirahezeMagicCSPEnabledServicesDefault = [
	'cloudflare',
	'discord',
	'font-awesome',
	'google-fonts',
	'jsdelivr',
	'wikimedia-base',
];

// Add mirabeta.org and nexttide.org to beta
if ( $wi->isBeta() ) {
	foreach ( $wgMirahezeMagicCSPHeaderEssential as $key => $value ) {
		$wgMirahezeMagicCSPHeaderEssential[$key][] = '*.nexttide.org';
		$wgMirahezeMagicCSPHeaderEssential[$key][] = '*.mirabeta.org';
	}
}

// This is the old, hard-coded CSP header. Kept here for compatibility purposes.
// It simply adds all possible services into the CSP to reobtain the full CSP.
$wgMirahezeMagicCSPHeaderDefault = $wgMirahezeMagicCSPHeaderEssential;
foreach ( $wgMirahezeMagicCSPServices as $service ) {
	foreach ( $service['sources'] as $directive => $domains ) {
		$wgMirahezeMagicCSPHeaderDefault[$directive] = array_values( array_unique(
			array_merge( $wgMirahezeMagicCSPHeaderDefault[$directive] ?? [], $domains )
		) );
	}
}

// Options shown on ManageWiki. Include the URLs explicitly in the label.
$wgMirahezeMagicCSPServiceOptions = [];
foreach ( $wgMirahezeMagicCSPServices as $key => $service ) {
	$lines = [ $service['label'] ];
	foreach ( $service['sources'] as $directive => $domains ) {
		$lines[] = $directive . ': ' . implode( ', ', $domains );
	}
	$wgMirahezeMagicCSPServiceOptions[implode( '<br>', $lines )] = $key;
}

// Per-wiki Content Security Policy additions
switch ( $wgDBname ) {
	case 'exttestwikibeta':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'script-src' => [
				'example.com',
			],
		];
		break;
	case 'actewiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'script-src' => [
				'flo.uri.sh',
			],
		];
		break;
	case 'cloudstreamwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'img-src' => [
				'hosted.weblate.org',
			],
		];
		break;
	case 'jwikiwiki':
	case 'jwmeetingwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'img-src' => [
				'cms-imgp.jw-cdn.org',
			],
		];
		break;
	case 'smutstonewiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'img-src' => [
				'cdn.smutstone.com',
			],
		];
		break;
	case 'ss14uawiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'connect-src' => [
				'ss14.com.ua',
			],
		];
		break;
	case 'wowlibrarywiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'script-src' => [
				'www.wowhead.com',
				'wow.zamimg.com',
			],
			'style-src' => [
				'wow.zamimg.com',
			],
			'img-src' => [
				'wow.zamimg.com',
			],
			'connect-src' => [
				'www.wowhead.com',
				'nether.wowhead.com',
				'wow.zamimg.com',
			],
		];
		break;
	case 'xyywiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'frame-src' => [
				'player.bilibili.com',
				'www.bilibili.com/blackboard/webplayer/',
				'player.youku.com',
				'v.qq.com',
			],
			'img-src' => [
				'*.hdslb.com',
			],
			'connect-src' => [
				'api.bilibili.com',
				'data.bilibili.com',
				'broadcast.chat.bilibili.com',
			],
			'media-src' => [
				'upos-hz-mirrorakam.akamaized.net',
			],
		];
		break;
	case 'cpopwiki':
	case 'zhninjagowiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'frame-src' => [
				'player.bilibili.com',
				'www.bilibili.com/blackboard/webplayer/',
				'player.youku.com',
			],
			'img-src' => [
				'*.hdslb.com',
			],
			'connect-src' => [
				'api.bilibili.com',
				'data.bilibili.com',
				'broadcast.chat.bilibili.com',
			],
			'media-src' => [
				'upos-hz-mirrorakam.akamaized.net',
			],
		];
		break;
	case 'adofaiwiki':
	case 'assassinscreedwiki':
	case 'bluearchivezhwiki':
	case 'bolanqiuwiki':
	case 'dlfmwiki':
	case 'ff14rpwiki':
	case 'fukafanswiki':
	case 'kardswiki':
	case 'memepediawiki':
	case 'mlpfanworkscnwiki':
	case 'newthreekingdomswiki':
	case 'redstonewiki':
	case 'takagi3wiki':
	case 'tigerzhangwiki':
	case 'utaitewiki':
	case 'vocaloidlyricswiki':
	case 'wixosswiki':
	case 'zhdoorswiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'frame-src' => [
				'player.bilibili.com',
				'www.bilibili.com/blackboard/webplayer/',
			],
			'img-src' => [
				'*.hdslb.com',
			],
			'connect-src' => [
				'api.bilibili.com',
				'data.bilibili.com',
				'broadcast.chat.bilibili.com',
			],
			'media-src' => [
				'upos-hz-mirrorakam.akamaized.net',
			],
		];
		break;
	case 'nrcwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'connect-src' => [
				'api.rocopedia.org',
				'cdn.rocopedia.org',
			],
			'script-src' => [
				'cdn.rocopedia.org',
			],
			'style-src' => [
				'cdn.rocopedia.org',
			],
			'img-src' => [
				'cdn.rocopedia.org',
			],
		];
		break;
	case 'gotwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'frame-src' => [
				'taborian.com',
			],
		];
		break;
	case 'befaestningdkwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'img-src' => [
				'kortdata.xn--befstning-i3a.dk',
			],
		];
		break;
	case 'blokotowiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'img-src' => [
				'api.blokoto.wiki',
			],
		];
		break;
	case 'soulframeruwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'frame-src' => [
				'https://3d.alca.gg',
			],
		];
		break;
	case 'upgxwiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'connect-src' => [
				'api.upgxwiki.com',
			],
		];
		break;
	case 'musipediasudoestewiki':
		$wgMirahezeMagicCSPHeaderOverrides = [
			'script-src' => [
				'vlibras.gov.br',
				'*.vlibras.gov.br',
			],
			'img-src' => [
				'vlibras.gov.br',
				'*.vlibras.gov.br',
			],
			'frame-src' => [
				'vlibras.gov.br',
				'*.vlibras.gov.br',
			],
			'connect-src' => [
				'vlibras.gov.br',
				'*.vlibras.gov.br',
			],
		];
		break;
	default:
		break;
}
