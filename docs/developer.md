# Developer guide

This is the public integration surface of Aouwal Static Site Export. Hooks are kept for the current major version (2.x). A deprecation is announced in the changelog and the old hook stays for at least one minor release.

Dependencies: none. The examples are plain PHP and work in a theme, a mu-plugin or a small site plugin.

## Hooks

| Hook | Type | Arguments | Since |
|---|---|---|---|
| `aouwal_export_dir` | filter | `string $dir` | 1.0 |
| `aouwal_deploy_timeout` | filter | `int $seconds` | 1.10.0 |
| `aouwal_gzip_available` | filter | `bool $available` | 1.13.0 |
| `aouwal_export_skipped` | action | `string $message` | 1.14.0 |
| `aouwal_discovery_chunk_size` | filter | `int $size, string $job_id, array $task` | 1.16.0 |
| `aouwal_finalize_budget` | filter | `int $seconds, string $job_id` | 1.16.0 |
| `aouwal_zip_chunk_limit` | filter | `int $files, string $job_id` | 1.16.0 |
| `aouwal_deploy_targets` | filter | `array $targets` | 2.2.0 |
| `aouwal_discovery_item` | filter | `array $item, string $url, string $kind, string $fingerprint` | 2.2.0 |
| `aouwal_serve_static` | filter | `bool $serve, string $relative_path` | 2.2.0 |
| `aouwal_export_finished` | action | `string $job_id, array $job, array $deploy_results` | 2.2.0 |

## Export directory

`aouwal_export_dir` changes the base folder for every export. The folder must be writable and should be outside the web root.

```php
add_filter( 'aouwal_export_dir', function ( $dir ) {
    return '/var/www/static-builds';
} );
```

`uninstall.php` uses the same filter, so a custom location is never left behind.

## Discovery and URL control

`aouwal_discovery_item` runs for every discovered URL. Return the item unchanged, change `fingerprint` or `kind`, or return `null` to drop it. PHP 7.4 is supported, so use `strpos()` rather than `str_contains()`.

```php
add_filter( 'aouwal_discovery_item', function ( $item, $url, $kind ) {
    if ( false !== strpos( $url, '/private/' ) ) {
        return null;
    }
    if ( 'post' === $kind && false !== strpos( $url, '/draft-preview/' ) ) {
        return null;
    }
    return $item;
}, 10, 3 );
```

To add URLs that are not in the WordPress URL set, use Settings > Assets & URLs > Additional URLs. The filter only sees URLs that discovery produced.

Tuning hooks:

```php
add_filter( 'aouwal_discovery_chunk_size', function ( $size, $job_id, $task ) {
    return 100;
}, 10, 3 );

add_filter( 'aouwal_finalize_budget', function ( $seconds, $job_id ) {
    return 10;
}, 10, 2 );

add_filter( 'aouwal_zip_chunk_limit', function ( $files, $job_id ) {
    return 100;
}, 10, 2 );
```

Lower values reduce per-request memory and time at the cost of more requests.

## Export finished

`aouwal_export_finished` fires once, after the ZIP, the baseline and any automatic deployment are done. The job array contains the final counts, stats and notices. Deployment results are empty when no target ran.

```php
add_action( 'aouwal_export_finished', function ( $job_id, $job, $deploy ) {
    $line = sprintf(
        "%s export %s: %d done, %d errors\n",
        current_time( 'mysql' ),
        $job_id,
        (int) $job['stats']['html_in'],
        (int) $job['notice'] ? 1 : 0
    );
    error_log( $line ); // Replace with your audit sink.
}, 10, 3 );
```

A skipped cron run (export lock or paused job) fires `aouwal_export_skipped` with the reason:

```php
add_action( 'aouwal_export_skipped', function ( $message ) {
    error_log( 'Static export skipped: ' . $message );
} );
```

## Static mode

`aouwal_serve_static` decides per request whether the static copy may be served. Return `false` to fall through to WordPress.

```php
add_filter( 'aouwal_serve_static', function ( $serve, $relative ) {
    if ( isset( $_COOKIE['aouwal_preview'] ) ) {
        return false;
    }
    if ( 0 === strpos( $relative, 'members/' ) ) {
        return false;
    }
    return $serve;
}, 10, 2 );
```

The plugin's own bypass list (logged-in users, POST, REST, previews, feeds, 404, WooCommerce cart and checkout, range requests, the crawl marker) runs before this filter and cannot be re-enabled by it.

## HTTP and gzip

```php
add_filter( 'aouwal_deploy_timeout', function ( $seconds ) {
    return 120;
} );

add_filter( 'aouwal_gzip_available', function ( $available ) {
    return $available && is_writable( WP_CONTENT_DIR );
} );
```

`aouwal_gzip_available` is a test seam: return `false` to hide the gzip setting on a host without zlib.

## Custom deployment target

Add a target to the registry. The target is enabled when `aouwal_deploy[<key>_enabled]` is truthy and the `configured` callback returns true.

```php
add_filter( 'aouwal_deploy_targets', function ( $targets ) {
    $targets['localdir'] = array(
        'label'       => 'Local folder',
        'description' => 'Copy the finished export to a server folder.',
        'configured'  => array( 'My_Local_Target', 'configured' ),
        'summary'     => array( 'My_Local_Target', 'summary' ),
        'test'        => array( 'My_Local_Target', 'test' ),
        'deploy'      => array( 'My_Local_Target', 'deploy' ),
        'rollback'    => array( 'My_Local_Target', 'rollback' ), // Optional.
        'keys'        => array( 'localdir_enabled', 'localdir_path' ),
    );
    return $targets;
} );

class My_Local_Target {
    protected static function option( $key, $default = '' ) {
        $o = get_option( 'aouwal_deploy', array() );
        return isset( $o[ $key ] ) ? $o[ $key ] : $default;
    }

    public static function configured() {
        return (bool) self::option( 'localdir_enabled' ) && '' !== (string) self::option( 'localdir_path' );
    }

    public static function summary() {
        return (string) self::option( 'localdir_path' );
    }

    public static function test() {
        $path = (string) self::option( 'localdir_path' );
        if ( '' === $path || ! is_dir( $path ) || ! is_writable( $path ) ) {
            return new WP_Error( 'localdir_path', 'The folder is missing or not writable.' );
        }
        return array( 'message' => 'Folder is writable.' );
    }

    public static function deploy( $job_id ) {
        $exporter = new AOUWAL_Exporter();
        $job      = $exporter->get_job( $job_id );
        if ( ! $job || empty( $job['output_dir'] ) ) {
            return array( 'target' => 'localdir', 'ok' => false, 'message' => 'Export not found.' );
        }

        $path = untrailingslashit( (string) self::option( 'localdir_path' ) );
        $fs   = AOUWAL_Writer::filesystem_instance();
        if ( ! $fs || ! $fs->is_dir( $path ) ) {
            return array( 'target' => 'localdir', 'ok' => false, 'message' => 'The target folder is missing.' );
        }

        // Replace this marker with your own transfer (rsync, API, copy_dir()).
        $written = $fs->put_contents(
            $path . '/aouwal-deploy.txt',
            'Exported job ' . $job_id . ' at ' . current_time( 'mysql' ),
            FS_CHMOD_FILE
        );

        return array(
            'target'  => 'localdir',
            'ok'      => (bool) $written,
            'message' => $written ? 'Marker written to ' . $path : 'Could not write to ' . $path,
        );
    }

    public static function rollback( $publication, $job ) {
        return array( 'target' => 'localdir', 'ok' => false, 'message' => 'Rollback is not implemented.' );
    }
}
```

Enable it in code (or in your own settings screen):

```php
$o = get_option( 'aouwal_deploy', array() );
$o['localdir_enabled'] = 1;
$o['localdir_path']    = '/var/www/static-builds';
update_option( 'aouwal_deploy', $o );
```

Notes:

- `deploy( $job_id )` must return an array with `target`, `ok` and `message`. Extra keys such as `files`, `url` or `commit` are stored as-is. Return `ok => false` for a handled failure; never throw.
- The deployment lock and the publication history are handled by `AOUWAL_Deploy::deploy_job()`.
- A target added through the filter appears in `targets()`, `enabled_targets()` and WP-CLI/REST deploys, but the built-in Deploy form does not generate settings fields for third-party targets. Provide your own settings screen or set the option in code.
- Do not store plain-text secrets in `aouwal_deploy`. Encrypt them with `AOUWAL_Network::encrypt()` and decrypt only inside the request that uses them.

## REST API

The HTTP API is documented in [rest-api.md](rest-api.md): start and advance exports, status, history, deploy, rollback and verify.

## WP-CLI and CI/CD

The `run` command writes exactly one JSON object to STDOUT when `--format=json` is used. Logs go to STDERR. Exit codes are `0` clean, `1` failed items or cancelled, and `2` could not start.

```yaml
name: Static export
on:
  workflow_dispatch:
  schedule:
    - cron: '0 2 * * *'
jobs:
  export:
    runs-on: ubuntu-latest
    steps:
      - name: Export
        run: |
          wp aouwal-static-export run --batch=10 --format=json \
            --output-dir="$PWD/site" --force > export.json
      - name: Upload the static site
        uses: actions/upload-artifact@v4
        with:
          name: static-site
          path: site
```

The job needs WP-CLI and this plugin installed in the WordPress directory. Keep the export JSON as a build artifact when you want counts and durations in CI.

## Version and deprecation policy

- Hooks in this document are stable for the 2.x line.
- A renamed or removed hook is announced in the changelog and the old name keeps working for at least one minor release.
- New hooks are additive; no hook changes the default behavior unless a callback opts in.
