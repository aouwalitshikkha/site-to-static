<?php
/**
 * Optional image optimization for exported media.
 *
 * Uses wp_get_image_editor(), so GD or Imagick support, WebP capability and
 * quality handling stay WordPress-native. Off by default; every failure keeps
 * the original file and records a reason.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Image_Optimizer
 */
class AOUWAL_Image_Optimizer {

	/**
	 * Allowed modes.
	 *
	 * @var string[]
	 */
	const MODES = array( 'off', 'compress', 'webp' );

	/**
	 * Per-request counters.
	 *
	 * @var array
	 */
	protected static $stats = array(
		'converted' => 0,
		'skipped'   => 0,
		'bytes_in'  => 0,
		'bytes_out' => 0,
		'reasons'   => array(),
		'budget'    => false,
	);

	/**
	 * Request deadline for conversions.
	 *
	 * @var int
	 */
	protected static $deadline = 0;

	/**
	 * Clear the counters and the request deadline.
	 *
	 * @return void
	 */
	public static function reset_stats() {
		self::$stats    = array(
			'converted' => 0,
			'skipped'   => 0,
			'bytes_in'  => 0,
			'bytes_out' => 0,
			'reasons'   => array(),
			'budget'    => false,
		);
		self::$deadline = 0;
	}

	/**
	 * Current counters.
	 *
	 * @return array
	 */
	public static function stats() {
		return self::$stats;
	}

	/**
	 * Active mode.
	 *
	 * @return string
	 */
	public static function mode() {
		$mode = (string) AOUWAL_Settings::get( 'image_optimization', 'off' );
		return in_array( $mode, self::MODES, true ) ? $mode : 'off';
	}

	/**
	 * Quality (30-100).
	 *
	 * @return int
	 */
	public static function quality() {
		return max( 30, min( 100, (int) AOUWAL_Settings::get( 'image_quality', 82 ) ) );
	}

	/**
	 * Largest file that may be converted.
	 *
	 * @return int Bytes.
	 */
	public static function max_bytes() {
		return max( 1, min( 100, (int) AOUWAL_Settings::get( 'image_max_mb', 10 ) ) ) * MB_IN_BYTES;
	}

	/**
	 * Seconds allowed per request.
	 *
	 * @return int
	 */
	public static function budget() {
		return max( 5, min( 120, (int) AOUWAL_Settings::get( 'image_budget', 20 ) ) );
	}

	/**
	 * Whether the image editor can write WebP.
	 *
	 * @return bool
	 */
	public static function webp_supported() {
		return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Optimize one written image file.
	 *
	 * @param string $path Absolute file path.
	 * @return array{converted:bool,webp:string,reason:string,bytes_in:int,bytes_out:int}
	 */
	public static function optimize( $path ) {
		$result = array(
			'converted' => false,
			'webp'      => '',
			'reason'    => '',
			'bytes_in'  => 0,
			'bytes_out' => 0,
		);

		$mode = self::mode();
		if ( 'off' === $mode || ! is_file( $path ) ) {
			return $result;
		}

		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
			return self::skip( $result, 'format' );
		}
		if ( 'webp' === $mode && ! self::webp_supported() ) {
			return self::skip( $result, 'webp-unsupported' );
		}

		$bytes              = (int) filesize( $path );
		$result['bytes_in'] = $bytes;
		if ( $bytes <= 0 ) {
			return self::skip( $result, 'empty' );
		}
		if ( $bytes > self::max_bytes() ) {
			return self::skip( $result, 'size' );
		}
		if ( self::over_budget() ) {
			return self::skip( $result, 'budget' );
		}

		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return self::skip( $result, 'editor' );
		}
		$editor->set_quality( self::quality() );

		if ( 'compress' === $mode ) {
			return self::compress( $editor, $path, $bytes, $result );
		}

		return self::to_webp( $editor, $path, $bytes, $result );
	}

	/**
	 * Re-encode in place when the result is smaller.
	 *
	 * @param WP_Image_Editor $editor Editor.
	 * @param string          $path   File.
	 * @param int             $bytes  Original size.
	 * @param array           $result Result.
	 * @return array
	 */
	protected static function compress( $editor, $path, $bytes, array $result ) {
		$mime = isset( $editor->mime_type ) ? (string) $editor->mime_type : '';
		if ( '' === $mime ) {
			$type = wp_check_filetype( $path );
			$mime = isset( $type['type'] ) ? (string) $type['type'] : '';
		}
		if ( '' === $mime ) {
			return self::skip( $result, 'format' );
		}

		$tmp   = $path . '.aouwal-tmp';
		$saved = $editor->save( $tmp, $mime );
		if ( is_wp_error( $saved ) ) {
			return self::skip( $result, 'editor' );
		}

		$out_path = isset( $saved['path'] ) ? (string) $saved['path'] : $tmp;
		$out      = (int) filesize( $out_path );
		if ( $out <= 0 || $out >= $bytes ) {
			self::delete_file( $out_path );
			return self::skip( $result, 'larger' );
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs || ! $fs->move( $out_path, $path, true ) ) {
			self::delete_file( $out_path );
			return self::skip( $result, 'write' );
		}

		return self::converted( $result, $bytes, $out );
	}

	/**
	 * Write a WebP sibling next to the original.
	 *
	 * @param WP_Image_Editor $editor Editor.
	 * @param string          $path   File.
	 * @param int             $bytes  Original size.
	 * @param array           $result Result.
	 * @return array
	 */
	protected static function to_webp( $editor, $path, $bytes, array $result ) {
		$webp = preg_replace( '/\.(?:jpe?g|png)$/i', '.webp', $path );
		if ( ! is_string( $webp ) || $webp === $path ) {
			return self::skip( $result, 'format' );
		}
		if ( is_file( $webp ) ) {
			if ( filemtime( $webp ) >= filemtime( $path ) ) {
				return self::skip( $result, 'exists' );
			}
			self::delete_file( $webp );
		}

		$saved = $editor->save( $webp, 'image/webp' );
		if ( is_wp_error( $saved ) ) {
			return self::skip( $result, 'webp' );
		}

		$out_path = isset( $saved['path'] ) ? (string) $saved['path'] : $webp;
		$out      = is_file( $out_path ) ? (int) filesize( $out_path ) : 0;
		if ( $out <= 0 || $out >= $bytes ) {
			self::delete_file( $out_path );
			return self::skip( $result, 'larger' );
		}

		$result['webp'] = $webp;
		return self::converted( $result, $bytes, $out );
	}

	/**
	 * Record a successful conversion.
	 *
	 * @param array $result Result.
	 * @param int   $in     Original bytes.
	 * @param int   $out    New bytes.
	 * @return array
	 */
	protected static function converted( array $result, $in, $out ) {
		++self::$stats['converted'];
		self::$stats['bytes_in']  += (int) $in;
		self::$stats['bytes_out'] += (int) $out;

		$result['converted'] = true;
		$result['bytes_out'] = (int) $out;
		return $result;
	}

	/**
	 * Record a skipped file.
	 *
	 * @param array  $result Result.
	 * @param string $reason Reason.
	 * @return array
	 */
	protected static function skip( array $result, $reason ) {
		++self::$stats['skipped'];
		self::$stats['reasons'][ $reason ] = isset( self::$stats['reasons'][ $reason ] ) ? self::$stats['reasons'][ $reason ] + 1 : 1;
		$result['reason']                  = (string) $reason;
		return $result;
	}

	/**
	 * Whether the request time or memory budget is exhausted.
	 *
	 * @return bool
	 */
	protected static function over_budget() {
		if ( 0 === self::$deadline ) {
			self::$deadline = time() + self::budget();
		}
		if ( time() >= self::$deadline ) {
			self::$stats['budget'] = true;
			return true;
		}

		$limit = (string) ini_get( 'memory_limit' );
		if ( '' !== $limit && '-1' !== $limit && function_exists( 'wp_convert_hr_to_bytes' ) ) {
			$max = (int) wp_convert_hr_to_bytes( $limit );
			if ( $max > 0 && memory_get_usage( true ) > ( $max * 0.8 ) ) {
				self::$stats['budget'] = true;
				return true;
			}
		}

		return false;
	}

	/**
	 * Delete a temporary file.
	 *
	 * @param string $path Path.
	 * @return void
	 */
	protected static function delete_file( $path ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( $fs && is_file( $path ) ) {
			$fs->delete( $path );
		}
	}
}
