<?php
/**
 * Server rule snippets for static hosts.
 *
 * Generates an Apache .htaccess file for the ZIP and copyable nginx rules for
 * the Deploy tab. Both target a static-only document root.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Server_Rules
 */
class AOUWAL_Server_Rules {

	/**
	 * Path prefix of the deployed site, for example "" or "/site".
	 *
	 * Uses the Public URL setting when present, otherwise the site URL.
	 *
	 * @return string
	 */
	public static function base_path() {
		$public = (string) AOUWAL_Settings::get( 'public_url', '' );
		$url    = '' !== $public ? $public : home_url( '/' );
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path   = untrailingslashit( $path );
		return '/' === $path ? '' : $path;
	}

	/**
	 * 404 document path for the deployed site.
	 *
	 * @return string
	 */
	public static function error_document() {
		$base = self::base_path();
		return $base . '/404.html';
	}

	/**
	 * Apache .htaccess content.
	 *
	 * @return string
	 */
	public static function apache() {
		$lines   = array();
		$lines[] = '# Static export server rules';
		if ( AOUWAL_Brand::should_include() ) {
			$lines[] = AOUWAL_Brand::text_comment();
		}
		$lines[] = 'DirectoryIndex index.html';
		$lines[] = 'ErrorDocument 404 ' . self::error_document();

		$uploads = AOUWAL_Settings::uploads_target();
		if ( '' !== $uploads ) {
			$base    = self::base_path();
			$lines[] = '';
			$lines[] = '<IfModule mod_rewrite.c>';
			$lines[] = '  RewriteEngine On';
			$lines[] = '  RewriteRule ^wp-content/uploads/(.*)$ ' . $base . '/' . $uploads . '/$1 [R=301,L]';
			$lines[] = '</IfModule>';
		}

		if ( AOUWAL_Settings::get( 'import_redirection', 0 ) ) {
			$imported = AOUWAL_Redirects::apache_lines();
			if ( ! empty( $imported ) ) {
				$lines[] = '';
				$lines   = array_merge( $lines, $imported );
			}
		}

		$lines[] = '';
		$lines[] = '<IfModule mod_expires.c>';
		$lines[] = '  ExpiresActive On';
		$lines[] = '  ExpiresByType text/css "access plus 30 days"';
		$lines[] = '  ExpiresByType application/javascript "access plus 30 days"';
		$lines[] = '  ExpiresByType image/png "access plus 1 year"';
		$lines[] = '  ExpiresByType image/jpeg "access plus 1 year"';
		$lines[] = '  ExpiresByType image/webp "access plus 1 year"';
		$lines[] = '  ExpiresByType image/avif "access plus 1 year"';
		$lines[] = '  ExpiresByType font/woff2 "access plus 1 year"';
		$lines[] = '</IfModule>';
		$lines[] = '';
		$lines[] = '<IfModule mod_deflate.c>';
		$lines[] = '  AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml';
		$lines[] = '</IfModule>';
		$lines[] = '';
		$lines[] = '<IfModule mod_headers.c>';
		$lines[] = '  <FilesMatch "\.(css|js)$">';
		$lines[] = '    Header set Cache-Control "public, max-age=2592000"';
		$lines[] = '  </FilesMatch>';
		$lines[] = '</IfModule>';
		$lines[] = '';
		$lines[] = '<FilesMatch "^\.">';
		$lines[] = '  Require all denied';
		$lines[] = '</FilesMatch>';
		$lines[] = '';

		return implode( "\n", $lines );
	}

	/**
	 * Nginx server block content.
	 *
	 * The snippet assumes the export is the document root. A subdirectory
	 * install also needs the location block adjusted, which the Deploy tab
	 * notes next to the copy button, while the 404 and uploads paths follow the
	 * configured base already.
	 *
	 * @return string
	 */
	public static function nginx() {
		$lines   = array();
		$lines[] = '# Static export server rules';
		if ( AOUWAL_Brand::should_include() ) {
			$lines[] = AOUWAL_Brand::text_comment();
		}
		$lines[] = 'location / {';
		$lines[] = '    try_files $uri $uri/ $uri/index.html =404;';
		$lines[] = '}';
		$lines[] = '';

		$base    = self::base_path();
		$uploads = AOUWAL_Settings::uploads_target();
		if ( '' !== $uploads ) {
			$lines[] = 'rewrite ^' . $base . '/wp-content/uploads/(.*)$ ' . $base . '/' . $uploads . '/$1 permanent;';
			$lines[] = '';
		}
		if ( AOUWAL_Settings::get( 'import_redirection', 0 ) ) {
			$imported = AOUWAL_Redirects::nginx_lines();
			if ( ! empty( $imported ) ) {
				$lines   = array_merge( $lines, $imported );
				$lines[] = '';
			}
		}
		$lines[] = 'error_page 404 ' . $base . '/404.html;';
		$lines[] = 'location = ' . $base . '/404.html {';
		$lines[] = '    internal;';
		$lines[] = '}';
		$lines[] = '';
		$lines[] = 'location ~* \.(css|js)$ {';
		$lines[] = '    expires 30d;';
		$lines[] = '    add_header Cache-Control "public";';
		$lines[] = '}';
		$lines[] = '';
		$lines[] = 'location ~* \.(png|jpe?g|gif|webp|avif|svg|woff2?|ttf|otf|eot)$ {';
		$lines[] = '    expires 1y;';
		$lines[] = '    add_header Cache-Control "public, immutable";';
		$lines[] = '}';
		$lines[] = '';
		$lines[] = 'gzip_static on;';
		$lines[] = '';

		return implode( "\n", $lines );
	}
}
