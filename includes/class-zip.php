<?php
/**
 * ZIP packaging.
 *
 * @package Aouwal_Static_Export
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AOUWAL_Zip
 */
class AOUWAL_Zip {

	/**
	 * Whether ZipArchive is available.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'ZipArchive' );
	}

	/**
	 * Build a manifest of every file in an export tree.
	 *
	 * The manifest lives outside the exported tree, so it is never packed.
	 * One relative path per line keeps each later request cheap.
	 *
	 * @param string $source_dir    Absolute source directory.
	 * @param string $manifest_path Absolute manifest path.
	 * @return array{files:int,bytes:int}|WP_Error
	 */
	public function manifest( $source_dir, $manifest_path ) {
		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			return new WP_Error( 'aouwal_zip_nodir', __( 'Output directory not found.', 'aouwal-static-site-export' ) );
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs ) {
			return new WP_Error( 'aouwal_zip_fs', __( 'Could not access the filesystem.', 'aouwal-static-site-export' ) );
		}

		$count    = 0;
		$bytes    = 0;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $source_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);

		// Write the manifest as it is walked. Building a path array and then a
		// single implode() kept two full copies of every filename in memory, so
		// a site with hundreds of thousands of files could exhaust PHP before
		// the first ZIP entry was added.
		try {
			$out = new SplFileObject( $manifest_path, 'wb' );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'aouwal_zip_manifest', __( 'Could not write the ZIP manifest.', 'aouwal-static-site-export' ) );
		}

		foreach ( $iterator as $item ) {
			// A symlink can point outside the export (an uploads shortcut, a
			// mounted file). Packing it would publish a file the site does not
			// own, so it is left out of the manifest and the archive.
			if ( $item->isLink() ) {
				continue;
			}

			$pathname = $item->getPathname();
			$relative = str_replace( '\\', '/', substr( $pathname, strlen( $source_dir ) + 1 ) );
			if ( $item->isDir() ) {
				$out->fwrite( $relative . "/\n" );
				++$count;
				continue;
			}
			$out->fwrite( $relative . "\n" );
			++$count;
			$bytes += (int) $item->getSize();
		}

		$out = null;

		return array(
			'files' => $count,
			'bytes' => $bytes,
		);
	}

	/**
	 * Add one bounded chunk of manifest files to a ZIP.
	 *
	 * Opening and closing the archive per request is deliberate: a timeout
	 * never leaves a handle open. locateName() skips files a previous attempt
	 * already added, so a retry cannot create duplicate entries.
	 *
	 * @param string $source_dir    Absolute source directory.
	 * @param string $zip_path      Absolute ZIP path.
	 * @param string $manifest_path Absolute manifest path.
	 * @param int    $offset        Number of manifest entries already packed.
	 * @param int    $limit         Maximum files to add in this call.
	 * @param int    $budget        Soft time budget in seconds.
	 * @return array{offset:int,done:bool,added:int}|WP_Error
	 */
	public function zip_chunk( $source_dir, $zip_path, $manifest_path, $offset = 0, $limit = 200, $budget = 15 ) {
		if ( ! self::available() ) {
			return new WP_Error( 'aouwal_zip_missing', __( 'The PHP zip extension is not available.', 'aouwal-static-site-export' ) );
		}

		/**
		 * Force a packaging failure in tests.
		 *
		 * Production returns null. The test suite returns a WP_Error here to
		 * exercise the real finalize and CLI error path without mocking the
		 * export workflow or relying on filesystem permissions.
		 */
		$forced = apply_filters( 'aouwal_zip_chunk_error', null, $source_dir, $zip_path, (int) $offset );
		if ( is_wp_error( $forced ) ) {
			return $forced;
		}

		$fs = AOUWAL_Writer::filesystem_instance();
		if ( ! $fs || ! $fs->exists( $manifest_path ) ) {
			return new WP_Error( 'aouwal_zip_manifest', __( 'The ZIP manifest is missing.', 'aouwal-static-site-export' ) );
		}

		// Read only the lines for this chunk. Expanding the whole manifest into
		// an array on every request made memory grow with the site even though
		// only $limit entries are added.
		try {
			$manifest = new SplFileObject( $manifest_path, 'r' );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'aouwal_zip_manifest', __( 'Could not read the ZIP manifest.', 'aouwal-static-site-export' ) );
		}
		$manifest->setFlags( SplFileObject::DROP_NEW_LINE | SplFileObject::SKIP_EMPTY );

		$offset = max( 0, (int) $offset );
		if ( $offset > 0 && ! file_exists( $zip_path ) ) {
			$offset = 0;
		}

		if ( $offset > 0 ) {
			try {
				$manifest->seek( $offset );
			} catch ( RuntimeException $e ) {
				$offset = 0;
				$manifest->rewind();
			}
		}

		$mode = 0 === $offset ? ( ZipArchive::CREATE | ZipArchive::OVERWRITE ) : ZipArchive::CREATE;

		if ( 0 === $offset && $fs->exists( $zip_path ) && ! $fs->delete( $zip_path ) ) {
			return new WP_Error( 'aouwal_zip_old_file', __( 'Could not remove the previous ZIP file. Check the uploads directory permissions.', 'aouwal-static-site-export' ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, $mode ) ) {
			return new WP_Error( 'aouwal_zip_open', __( 'Could not create the ZIP archive.', 'aouwal-static-site-export' ) );
		}

		$added  = 0;
		$read   = 0;
		$start  = microtime( true );
		$source = rtrim( $source_dir, '/\\' );

		while ( ! $manifest->eof() && $read < $limit ) {
			$relative = $manifest->current();
			$manifest->next();
			++$read;

			if ( ! is_string( $relative ) || '' === $relative ) {
				continue;
			}

			if ( '/' === substr( $relative, -1 ) ) {
				$dir = rtrim( $relative, '/' );
				if ( '' !== $dir && false === $zip->locateName( $relative ) && false === $zip->locateName( $dir ) ) {
					if ( $zip->addEmptyDir( $dir ) ) {
						++$added;
					}
				}
			} else {
				$pathname = $source . '/' . $relative;
				if ( is_file( $pathname ) && ! is_link( $pathname ) && false === $zip->locateName( $relative ) ) {
					if ( $zip->addFile( $pathname, $relative ) ) {
						++$added;
					}
				}
			}

			if ( $added >= $limit || ( microtime( true ) - $start ) >= $budget ) {
				break;
			}
		}

		$offset += $read;
		$zip->close();

		return array(
			'offset' => $offset,
			'done'   => $manifest->eof(),
			'added'  => $added,
		);
	}

	/**
	 * Verify a finished ZIP against a manifest entry count.
	 *
	 * @param string $zip_path Absolute ZIP path.
	 * @param int    $expected Expected file count.
	 * @return bool
	 */
	public function verify( $zip_path, $expected ) {
		if ( ! self::available() ) {
			return false;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path ) ) {
			return false;
		}
		$count = $zip->numFiles;
		$zip->close();
		return (int) $count === (int) $expected;
	}

	/**
	 * Delete a manifest file through WP_Filesystem.
	 *
	 * @param string $manifest_path Absolute path.
	 * @return void
	 */
	public function delete_manifest( $manifest_path ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( $fs && $fs->exists( $manifest_path ) ) {
			$fs->delete( $manifest_path );
		}
	}

	/**
	 * Zip a directory.
	 *
	 * ZipArchive and RecursiveDirectoryIterator have no WP_Filesystem
	 * equivalent: the extension writes the archive itself and the SPL
	 * iterator only enumerates paths. That is the one deliberate exception to
	 * the plugin's "all filesystem access goes through WP_Filesystem" rule.
	 * Both operate strictly inside $source_dir, which the caller has already
	 * validated with AOUWAL_Writer::is_within_output_dir(): every path added
	 * to the archive is derived from the iterator below, so nothing outside
	 * the job output directory can be packaged. The existing ZIP file, by
	 * contrast, is removed through WP_Filesystem like every other delete.
	 *
	 * @param string $source_dir Absolute source directory.
	 * @param string $zip_path   Absolute destination zip path.
	 * @return int|WP_Error Number of files added, or WP_Error.
	 */
	public function zip_dir( $source_dir, $zip_path ) {
		if ( ! self::available() ) {
			return new WP_Error( 'aouwal_zip_missing', __( 'The PHP zip extension is not available.', 'aouwal-static-site-export' ) );
		}

		$source_dir = rtrim( $source_dir, '/\\' );
		if ( ! is_dir( $source_dir ) ) {
			return new WP_Error( 'aouwal_zip_nodir', __( 'Output directory not found.', 'aouwal-static-site-export' ) );
		}

		if ( file_exists( $zip_path ) ) {
			$fs = AOUWAL_Writer::filesystem_instance();
			if ( ! $fs || ! $fs->delete( $zip_path ) ) {
				return new WP_Error( 'aouwal_zip_old_file', __( 'Could not remove the previous ZIP file. Check the uploads directory permissions.', 'aouwal-static-site-export' ) );
			}
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'aouwal_zip_open', __( 'Could not create the ZIP archive.', 'aouwal-static-site-export' ) );
		}

		$count    = 0;
		$entries  = 0;
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $source_dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $item ) {
			// Symlinks are skipped for the same reason as in manifest(): they
			// can resolve to a file outside the export folder.
			if ( $item->isLink() ) {
				continue;
			}

			$pathname = $item->getPathname();
			$relative = str_replace( '\\', '/', substr( $pathname, strlen( $source_dir ) + 1 ) );

			if ( $item->isDir() ) {
				if ( ! $zip->addEmptyDir( $relative ) ) {
					$zip->close();
					$this->delete_partial_zip( $zip_path );
					return new WP_Error( 'aouwal_zip_dir', __( 'A folder could not be added to the ZIP archive.', 'aouwal-static-site-export' ) );
				}
				++$entries;
				continue;
			}

			if ( ! $zip->addFile( $pathname, $relative ) ) {
				$zip->close();
				$this->delete_partial_zip( $zip_path );
				return new WP_Error( 'aouwal_zip_file', __( 'A file could not be added to the ZIP archive.', 'aouwal-static-site-export' ) );
			}
			++$count;
			++$entries;
		}

		if ( ! $zip->close() ) {
			$this->delete_partial_zip( $zip_path );
			return new WP_Error( 'aouwal_zip_close', __( 'The ZIP archive could not be finalized.', 'aouwal-static-site-export' ) );
		}

		$check = new ZipArchive();
		if ( true !== $check->open( $zip_path ) ) {
			$this->delete_partial_zip( $zip_path );
			return new WP_Error( 'aouwal_zip_read', __( 'The finished ZIP archive could not be read back.', 'aouwal-static-site-export' ) );
		}
		$num = $check->numFiles;
		$check->close();
		if ( (int) $num !== (int) $entries ) {
			$this->delete_partial_zip( $zip_path );
			return new WP_Error( 'aouwal_zip_count', __( 'The finished ZIP archive does not contain every exported file.', 'aouwal-static-site-export' ) );
		}

		return $count;
	}

	/**
	 * Delete an incomplete archive after a packaging failure.
	 *
	 * @param string $zip_path Archive path.
	 * @return void
	 */
	protected function delete_partial_zip( $zip_path ) {
		$fs = AOUWAL_Writer::filesystem_instance();
		if ( $fs && $fs->exists( $zip_path ) ) {
			$fs->delete( $zip_path );
		}
	}
}
