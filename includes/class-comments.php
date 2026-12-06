<?php
/**
 * Optional third-party comments embed for exported posts.
 *
 * The native WordPress comment area is still removed. When a provider is
 * configured, a placeholder is left in the same place (or after the article)
 * and replaced with a provider container plus a lazy loader.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Comments
 */
class AOUWAL_Comments {

	/**
	 * Marker left in the DOM and replaced after serialization.
	 */
	const MARKER = 'aouwal-comments-placeholder';

	/**
	 * Providers.
	 *
	 * @return string[]
	 */
	public static function providers() {
		return array( 'none', 'disqus', 'giscus', 'utterances', 'isso', 'custom' );
	}

	/**
	 * Selected provider.
	 *
	 * @return string
	 */
	public static function provider() {
		$provider = (string) AOUWAL_Settings::get( 'comments_provider', 'none' );

		return in_array( $provider, self::providers(), true ) ? $provider : 'none';
	}

	/**
	 * Whether every field the selected provider needs is present.
	 *
	 * @return bool
	 */
	public static function configured() {
		switch ( self::provider() ) {
			case 'disqus':
				return '' !== (string) AOUWAL_Settings::get( 'comments_shortname', '' );
			case 'giscus':
				return '' !== (string) AOUWAL_Settings::get( 'comments_repo', '' )
					&& '' !== (string) AOUWAL_Settings::get( 'comments_repo_id', '' )
					&& '' !== (string) AOUWAL_Settings::get( 'comments_category_id', '' );
			case 'utterances':
				return '' !== (string) AOUWAL_Settings::get( 'comments_repo', '' );
			case 'isso':
				return '' !== (string) AOUWAL_Settings::get( 'comments_isso_url', '' );
			case 'custom':
				return '' !== trim( (string) AOUWAL_Settings::get( 'comments_custom', '' ) );
			default:
				return false;
		}
	}

	/**
	 * Whether this URL should get the embed.
	 *
	 * @param string $source_url Source URL.
	 * @param string $local_path Local path.
	 * @return bool
	 */
	protected static function applies( $source_url, $local_path ) {
		static $cache = array();

		if ( ! self::configured() || '404.html' === $local_path ) {
			return false;
		}

		$key = (string) $source_url;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$post_id = url_to_postid( $key );
		if ( ! $post_id ) {
			$cache[ $key ] = false;
			return false;
		}

		$type  = (string) get_post_type( $post_id );
		$allow = ( 'post' === $type ) || ( 'page' === $type && (bool) AOUWAL_Settings::get( 'comments_on_pages', 0 ) );

		$cache[ $key ] = $allow;

		return $allow;
	}

	/**
	 * Leave a marker where the comment area was.
	 *
	 * @param DOMDocument $doc        Document.
	 * @param DOMXPath    $xpath      XPath.
	 * @param string      $source_url Source URL.
	 * @param string      $local_path Local path.
	 * @return void
	 */
	public static function mark( DOMDocument $doc, DOMXPath $xpath, $source_url, $local_path ) {
		if ( ! self::applies( $source_url, $local_path ) ) {
			return;
		}

		$queries = array(
			'//*[contains(@class,"comments-area")]',
			'//*[contains(@class,"comment-area")]',
			'//*[@id="comments"]',
		);

		$node = null;
		foreach ( $queries as $query ) {
			$found = $xpath->query( $query );
			if ( $found && $found->length > 0 ) {
				$node = $found->item( 0 );
				break;
			}
		}

		$marker = $doc->createComment( self::MARKER );

		if ( $node && $node->parentNode ) {
			$node->parentNode->insertBefore( $marker, $node );
			return;
		}

		foreach ( array( '//article', '//main', '//*[contains(@class,"entry-content")]' ) as $query ) {
			$found = $xpath->query( $query );
			if ( $found && $found->length > 0 ) {
				$found->item( 0 )->appendChild( $marker );
				return;
			}
		}

		$body = $xpath->query( '//body' );
		if ( $body && $body->length > 0 ) {
			$body->item( 0 )->appendChild( $marker );
		}
	}

	/**
	 * Replace the marker with the provider container and lazy loader.
	 *
	 * @param string $html       Serialized HTML.
	 * @param string $source_url Source URL.
	 * @param string $local_path Local path.
	 * @return string
	 */
	public static function render( $html, $source_url, $local_path ) {
		$marker = '<!--' . self::MARKER . '-->';
		if ( false === strpos( $html, $marker ) || ! self::applies( $source_url, $local_path ) ) {
			return $html;
		}

		return str_replace( $marker, self::markup(), $html );
	}

	/**
	 * Provider container and loader.
	 *
	 * @return string
	 */
	protected static function markup() {
		$provider = self::provider();

		if ( 'custom' === $provider ) {
			return '<div id="aouwal-comments" class="aouwal-comments aouwal-comments--custom">'
				. (string) AOUWAL_Settings::get( 'comments_custom', '' )
				. '</div>';
		}

		$attrs = array(
			'id'            => 'aouwal-comments',
			'class'         => 'aouwal-comments aouwal-comments--' . $provider,
			'data-provider' => $provider,
			'data-lazy'     => AOUWAL_Settings::get( 'comments_lazy', 1 ) ? '1' : '0',
			'data-src'      => '',
		);
		$inner = '';
		$extra = array();

		switch ( $provider ) {
			case 'disqus':
				$shortname         = (string) AOUWAL_Settings::get( 'comments_shortname', '' );
				$attrs['data-src'] = 'https://' . rawurlencode( $shortname ) . '.disqus.com/embed.js';
				$inner             = '<div id="disqus_thread"></div>';
				break;

			case 'giscus':
				$attrs['data-src']               = 'https://giscus.app/client.js';
				$extra['data-repo']              = (string) AOUWAL_Settings::get( 'comments_repo', '' );
				$extra['data-repo-id']           = (string) AOUWAL_Settings::get( 'comments_repo_id', '' );
				$extra['data-category']          = (string) AOUWAL_Settings::get( 'comments_category', '' );
				$extra['data-category-id']       = (string) AOUWAL_Settings::get( 'comments_category_id', '' );
				$extra['data-mapping']           = self::mapping( (string) AOUWAL_Settings::get( 'comments_mapping', 'pathname' ) );
				$extra['data-strict']            = '0';
				$extra['data-reactions-enabled'] = '1';
				$extra['data-emit-metadata']     = '0';
				$extra['data-input-position']    = 'bottom';
				$extra['data-theme']             = (string) AOUWAL_Settings::get( 'comments_theme', 'preferred_color_scheme' );
				$extra['data-lang']              = 'en';
				$extra['crossorigin']            = 'anonymous';
				break;

			case 'utterances':
				$attrs['data-src']        = 'https://utteranc.es/client.js';
				$extra['data-repo']       = (string) AOUWAL_Settings::get( 'comments_repo', '' );
				$extra['data-issue-term'] = self::mapping( (string) AOUWAL_Settings::get( 'comments_issue_term', 'pathname' ) );
				$extra['data-theme']      = (string) AOUWAL_Settings::get( 'comments_theme', 'preferred-color-scheme' );
				$extra['crossorigin']     = 'anonymous';
				break;

			case 'isso':
				$url                = untrailingslashit( (string) AOUWAL_Settings::get( 'comments_isso_url', '' ) );
				$attrs['data-src']  = $url . '/js/embed.min.js';
				$extra['data-isso'] = $url;
				$inner              = '<section id="isso-thread"></section>';
				break;
		}

		$container = '<div';
		foreach ( $attrs as $name => $value ) {
			$container .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		foreach ( $extra as $name => $value ) {
			$container .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		$container .= '>' . $inner . '</div>';

		return $container . self::loader();
	}

	/**
	 * Lazy loader that copies data attributes to the provider script.
	 *
	 * @return string
	 */
	protected static function loader() {
		$js = '!(function(){var c=document.getElementById("aouwal-comments");if(!c)return;'
			. 'var load=function(){if(c.getAttribute("data-loaded"))return;c.setAttribute("data-loaded","1");'
			. 'var s=document.createElement("script");s.async=true;s.src=c.getAttribute("data-src");'
			. 'if(c.getAttribute("crossorigin"))s.crossOrigin="anonymous";'
			. 'for(var i=0;i<c.attributes.length;i++){var a=c.attributes[i];'
			. 'if(a.name.indexOf("data-")===0&&a.name!=="data-src"&&a.name!=="data-provider"&&a.name!=="data-loaded")s.setAttribute(a.name,a.value);}'
			. 'if(c.getAttribute("data-provider")==="disqus"){window.disqus_config=function(){this.page.url=location.href;this.page.identifier=location.pathname;};}'
			. 'c.appendChild(s);};'
			. 'if(c.getAttribute("data-lazy")==="0"||!("IntersectionObserver" in window)){load();}else{var o=new IntersectionObserver(function(e){if(e[0].isIntersecting){o.disconnect();load();}},{rootMargin:"400px"});o.observe(c);}})();';

		return '<script>' . $js . '</script>';
	}

	/**
	 * Allowed mapping values.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function mapping( $value ) {
		return in_array( $value, array( 'pathname', 'url', 'title', 'og:title' ), true ) ? $value : 'pathname';
	}
}
