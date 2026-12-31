<?php
/**
 * Which files in the uploads folder are worth a look, and why: by their name, and by what they contain.
 *
 * A listed file is not proven to be harmful, and a file that is not listed is not proven to be safe.
 *
 * @package EngineScript_Site_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Bytes read from the start of a file, and again from its end, to look for hidden code.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_READ_BYTES = 65536;

/**
 * Bytes of an SVG image, or of a file with server rules, that are read.
 *
 * @since 2.8.0
 */
const ES_SITE_OPTIMIZER_UPLOADS_READ_ALL_BYTES = 1048576;

/**
 * Get the file name endings that put a file on a list.
 *
 * @since 2.8.0
 * @return array<string, array<int, string>> Lowercase endings without the dot, by group.
 */
function es_optimizer_uploads_endings(): array {
	return [
		// What a web server may run, depending on how it is set up.
		'server'   => [ 'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'pht', 'phtm', 'phtml', 'phar', 'cgi', 'fcgi', 'pl', 'py', 'rb', 'sh', 'bash', 'asp', 'aspx', 'ashx', 'asmx', 'cfm', 'jsp', 'jspx', 'shtml', 'shtm', 'stm' ],
		// What a browser runs from the address of the site, and what a computer runs after a download.
		'visitors' => [ 'html', 'htm', 'xhtml', 'xht', 'js', 'mjs', 'swf', 'exe', 'msi', 'msix', 'appx', 'bat', 'cmd', 'scr', 'pif', 'ps1', 'vbs', 'vbe', 'jse', 'wsf', 'hta', 'lnk', 'reg', 'jar', 'apk', 'ipa', 'dmg', 'pkg', 'deb', 'rpm', 'crx', 'xpi' ],
		// What was not made to be read by everyone.
		'private'  => [ 'sql', 'sqlite', 'sqlite3', 'db', 'mdb', 'dump', 'log', 'env', 'bak', 'old', 'orig', 'save', 'swp', 'swo', 'p12', 'pfx', 'ppk', 'kdbx', 'htpasswd', 'wpress', 'jpa', 'daf' ],
	];
}

/**
 * Get the endings of files whose contents are not searched for code: archives, sound, video, and fonts.
 *
 * An archive holds whole files, so code in it hides nothing, and the others are large.
 *
 * @since 2.8.0
 * @return array<int, string> Lowercase endings without the dot.
 */
function es_optimizer_uploads_unread_endings(): array {
	return [ 'zip', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'zst', '7z', 'rar', 'mp3', 'm4a', 'ogg', 'oga', 'opus', 'wav', 'flac', 'aac', 'wma', 'mp4', 'm4v', 'mov', 'avi', 'wmv', 'mkv', 'webm', 'mpg', 'mpeg', 'ogv', '3gp', '3g2', 'woff', 'woff2', 'ttf', 'otf', 'eot' ];
}

/**
 * Check a file of the uploads folder.
 *
 * @since 2.8.0
 * @param string $path Full path.
 * @param string $name File name.
 * @return array{group: string, reason: string, offset: int}|null Group of the list, why the file is on it, and where in the file the reason stands; null for a file that is not listed.
 */
function es_optimizer_uploads_check_file( string $path, string $name ): ?array {
	// A link leads out of the folder, so what it leads to is never read.
	if ( is_link( $path ) ) {
		return es_optimizer_uploads_finding( 'hidden', 'link' );
	}

	$by_name = es_optimizer_uploads_check_name( $name );

	if ( null !== $by_name && 'visitors' !== $by_name['group'] ) {
		return es_optimizer_uploads_is_harmless( $path, $name, $by_name ) ? null : $by_name;
	}

	$by_contents = es_optimizer_uploads_check_contents( $path, es_optimizer_uploads_ending( $name ) );

	if ( null !== $by_contents || null === $by_name ) {
		return $by_contents;
	}

	return es_optimizer_uploads_is_harmless( $path, $name, $by_name ) ? null : $by_name;
}

/**
 * Describe why a file is listed.
 *
 * @since 2.8.0
 * @param string $group  Group: 'server', 'hidden', 'rules', 'visitors', or 'private'.
 * @param string $reason Reason.
 * @param int    $offset Where in the file the reason stands.
 * @return array{group: string, reason: string, offset: int} Finding.
 */
function es_optimizer_uploads_finding( string $group, string $reason, int $offset = 0 ): array {
	return [
		'group'  => $group,
		'reason' => $reason,
		'offset' => $offset,
	];
}

/**
 * Get the ending of a file name.
 *
 * @since 2.8.0
 * @param string $name File name.
 * @return string Lowercase ending without the dot, or an empty string.
 */
function es_optimizer_uploads_ending( string $name ): string {
	$dot = strrpos( $name, '.' );

	return false === $dot ? '' : strtolower( substr( $name, $dot + 1 ) );
}

/**
 * Check a file by its name alone.
 *
 * @since 2.8.0
 * @param string $name File name.
 * @return array{group: string, reason: string, offset: int}|null Finding, or null when the name says nothing.
 */
function es_optimizer_uploads_check_name( string $name ): ?array {
	if ( es_optimizer_uploads_is_odd_name( $name ) ) {
		return es_optimizer_uploads_finding( 'hidden', 'odd_name' );
	}

	$name = strtolower( $name );

	if ( in_array( $name, [ '.htaccess', '.user.ini', 'php.ini', 'web.config' ], true ) ) {
		return es_optimizer_uploads_finding( 'rules', 'rules' );
	}

	$ending = es_optimizer_uploads_ending( $name );

	foreach ( es_optimizer_uploads_endings() as $group => $endings ) {
		// Windows keeps small copies of a folder's images in a file of this name.
		if ( in_array( $ending, $endings, true ) && 'thumbs.db' !== $name ) {
			return es_optimizer_uploads_finding( $group, 'server' === $group ? 'server_code' : $group );
		}
	}

	return match ( true ) {
		// Some servers run a file when any of its endings is one of these.
		1 === preg_match( '/\.(?:php[0-9]?|phtml|pht|phar|aspx?|jsp|cgi)\./', $name ) => es_optimizer_uploads_finding( 'hidden', 'double_ending' ),
		es_optimizer_uploads_is_private_name( $name, $ending ) => es_optimizer_uploads_finding( 'private', 'private' ),
		default => null,
	};
}

/**
 * Check whether a file name hides its real ending or cannot be read as it is shown.
 *
 * @since 2.8.0
 * @param string $name File name.
 * @return bool Whether it ends in a dot or space, or has a character that cannot be seen or that turns the text around.
 */
function es_optimizer_uploads_is_odd_name( string $name ): bool {
	return rtrim( $name, '. ' ) !== $name
		|| 1 === preg_match( '/[\x00-\x1F\x7F]/', $name )
		|| 1 === preg_match( '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', $name );
}

/**
 * Check whether a file looks like a secret or a backup by its name.
 *
 * @since 2.8.0
 * @param string $name   Lowercase file name.
 * @param string $ending Its ending.
 * @return bool Whether it does.
 */
function es_optimizer_uploads_is_private_name( string $name, string $ending ): bool {
	if ( str_starts_with( $name, '.env' ) || str_starts_with( $name, 'wp-config' ) || str_ends_with( $name, '~' ) || 'error_log' === $name ) {
		return true;
	}

	// Archives are normal downloads, unless their names say that they hold the site or its database. After the name of WordPress only a date or number may follow, because names of plugins start with it too.
	return in_array( $ending, [ 'zip', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'zst', '7z', 'rar' ], true )
		&& 1 === preg_match( '/(?:^|[^a-z])(?:(?:backups?|bak|dump|database|db|sql|mysql|public_html|htdocs|www|wp-content)(?:[^a-z]|$)|WordPress[^a-z]*\.)/i', $name );
}

/**
 * Check whether a file that is listed by its name only protects its folder, as WordPress and many plugins do.
 *
 * @since 2.8.0
 * @param string                                            $path    Full path.
 * @param string                                            $name    File name.
 * @param array{group: string, reason: string, offset: int} $by_name Finding by the name.
 * @return bool Whether it holds nothing that runs, and no rule that opens anything.
 */
function es_optimizer_uploads_is_harmless( string $path, string $name, array $by_name ): bool {
	if ( 'server_code' === $by_name['reason'] ) {
		return 1 === preg_match( '/\.ph(?:p[0-9]?|tml?)\z/i', $name ) && es_optimizer_uploads_is_idle_php( es_optimizer_uploads_read( $path, 0, 4096 ), (int) filesize( $path ) );
	}

	if ( '.htaccess' === strtolower( $name ) ) {
		return es_optimizer_uploads_only_denies( es_optimizer_uploads_read( $path, 0, ES_SITE_OPTIMIZER_UPLOADS_READ_ALL_BYTES ) );
	}

	return in_array( strtolower( $name ), [ 'index.html', 'index.htm' ], true ) && es_optimizer_uploads_is_blank_page( es_optimizer_uploads_read( $path, 0, 4096 ), (int) filesize( $path ) );
}

/**
 * Read a part of a file.
 *
 * @since 2.8.0
 * @param string $path   Full path of a file in the uploads folder.
 * @param int    $offset Where to start.
 * @param int    $length Bytes to read at most.
 * @return string|null Contents, or null when the file cannot be read.
 */
function es_optimizer_uploads_read( string $path, int $offset, int $length ): ?string {
	// Reading a pipe or a device could wait for ever.
	if ( ! is_file( $path ) || ! is_readable( $path ) ) {
		return null;
	}

	$contents = file_get_contents( $path, false, null, max( 0, $offset ), max( 0, $length ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- A local file of the uploads folder.

	return is_string( $contents ) ? $contents : null;
}

/**
 * Check whether a PHP file does nothing: it holds only comments, or its first statement ends it.
 *
 * WordPress and plugins put such files in folders so that a server does not list them, and some keep data
 * behind an exit(). A comment line with a question mark is not accepted, because a closing tag in it ends PHP.
 *
 * @since 2.8.0
 * @param string|null $code Start of the file, or null when it cannot be read.
 * @param int         $size Size of the file in bytes.
 * @return bool Whether it does nothing.
 */
function es_optimizer_uploads_is_idle_php( ?string $code, int $size ): bool {
	if ( null === $code || '' === trim( $code ) ) {
		return null !== $code && strlen( $code ) === $size;
	}

	$stop  = '(?:exit|die)\s*(?:\(\s*(?:[0-9]*|\'[^\'\\\\]*\'|"[^"\\\\$]*")\s*\)\s*)?';
	$guard = 'defined\s*\(\s*([\'"])ABSPATH\1\s*\)\s*(?:\|\||or)\s*' . $stop . ';';
	$idle  = '\A(?:\xEF\xBB\xBF)?\s*<\?php(?=\s|\z)(?:\s|/\*(?:[^*]|\*(?!/))*+\*/|(?://|\#(?!\[))[^\r\n?]*+(?:[\r\n]|\z)|' . $guard . ')*+';

	return 1 === preg_match( '~' . $idle . $stop . '(?:;|\?>)~i', $code )
		|| ( strlen( $code ) === $size && 1 === preg_match( '~' . $idle . '(?:\?>\s*)?\z~i', $code ) );
}

/**
 * Check whether an .htaccess file holds nothing but rules that deny access or switch something off.
 *
 * @since 2.8.0
 * @param string|null $rules Contents, or null when the file cannot be read.
 * @return bool Whether each of its lines is known to be harmless.
 */
function es_optimizer_uploads_only_denies( ?string $rules ): bool {
	if ( null === $rules || strlen( $rules ) >= ES_SITE_OPTIMIZER_UPLOADS_READ_ALL_BYTES ) {
		return false;
	}

	$known = [
		'#.*',
		'<\/?(?:IfModule|IfVersion|Files|FilesMatch|Limit|LimitExcept|RequireAll|RequireAny|RequireNone)\b[^>]*>',
		'(?:Order|Allow|Deny|Satisfy|Require|IndexIgnore)\s.*',
		'Options(?:\s+-\w+)+',
		'php_(?:admin_)?flag\s+engine\s+(?:off|0)',
		'Remove(?:Handler|Type)\s.*',
		'SetHandler\s+(?:none|default-handler)',
		'ForceType\s+(?:text\/plain|application\/octet-stream)',
		'Header\s+(?:always\s+)?(?:set|append)\s+(?:X-Robots-Tag|X-Content-Type-Options|Content-Disposition|Content-Security-Policy)\s.*',
		'RewriteEngine\s+(?:on|off)',
		'RewriteRule\s+\S+\s+-\s+\[(?:F|R=40[34]|L|NC|,)+\]',
	];

	// A line that ends in a backslash goes on in the next one.
	foreach ( explode( "\n", (string) preg_replace( '/\\\\\r?\n/', ' ', $rules ) ) as $line ) {
		$line = trim( $line );

		if ( '' !== $line && 1 !== preg_match( '/\A(?:' . implode( '|', $known ) . ')\z/i', $line ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Check whether an index page is blank, as the ones that keep a server from listing a folder.
 *
 * @since 2.8.0
 * @param string|null $page Contents, or null when the file cannot be read.
 * @param int         $size Size of the file in bytes.
 * @return bool Whether it has no links, no code, and nothing it loads.
 */
function es_optimizer_uploads_is_blank_page( ?string $page, int $size ): bool {
	return null !== $page && $size <= 512 && 1 !== preg_match( '~\bon\w+\s*=|<(?!/?(?:html|head|body|title|p|h1)\b|!--|!doctype\b)~i', $page );
}

/**
 * Check a file by its contents.
 *
 * @since 2.8.0
 * @param string $path   Full path.
 * @param string $ending Ending of its name.
 * @return array{group: string, reason: string, offset: int}|null Finding, or null when nothing was found or the file cannot be read.
 */
function es_optimizer_uploads_check_contents( string $path, string $ending ): ?array {
	if ( in_array( $ending, es_optimizer_uploads_unread_endings(), true ) ) {
		return null;
	}

	$start = es_optimizer_uploads_read( $path, 0, 'svg' === $ending ? ES_SITE_OPTIMIZER_UPLOADS_READ_ALL_BYTES : ES_SITE_OPTIMIZER_UPLOADS_READ_BYTES );

	if ( null === $start || '' === $start ) {
		return null;
	}

	$found = es_optimizer_uploads_check_text( $start, 0, $ending );
	$read  = strlen( $start );
	$size  = (int) filesize( $path );

	if ( null !== $found || $size <= $read ) {
		return $found;
	}

	// The parts overlap by some bytes, so that code across their border is found too.
	$from = max( $read - 64, $size - ES_SITE_OPTIMIZER_UPLOADS_READ_BYTES );

	return es_optimizer_uploads_check_text( es_optimizer_uploads_read( $path, $from, ES_SITE_OPTIMIZER_UPLOADS_READ_BYTES ) ?? '', $from, $ending );
}

/**
 * Look for hidden code in a part of a file.
 *
 * @since 2.8.0
 * @param string $text   Part of the file.
 * @param int    $from   Where in the file it starts.
 * @param string $ending Ending of the file's name.
 * @return array{group: string, reason: string, offset: int}|null Finding, or null when nothing was found.
 */
function es_optimizer_uploads_check_text( string $text, int $from, string $ending ): ?array {
	$patterns = [
		// The short form needs some readable text after it: its three characters alone also occur in images by chance.
		'code'        => '/<\?php[\s\/]|<\?=\s*[$`(][\x20-\x7E]{6}|__HALT_COMPILER\s*\(/i',
		'private_key' => '/-----BEGIN [A-Z ]{0,20}PRIVATE KEY-----/',
	];

	if ( 'svg' === $ending ) {
		$patterns['svg_script'] = '/<(?:[\w-]+:)?(?:script|foreignObject|iframe)\b|\son[a-z]+\s*=|javascript:|<!ENTITY/i';
	}

	$groups = [
		'code'        => 'hidden',
		'private_key' => 'private',
		'svg_script'  => 'visitors',
	];

	foreach ( $patterns as $reason => $pattern ) {
		if ( 1 === preg_match( $pattern, $text, $match, PREG_OFFSET_CAPTURE ) ) {
			return es_optimizer_uploads_finding( $groups[ $reason ], $reason, $from + $match[0][1] );
		}
	}

	return null;
}
