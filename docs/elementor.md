# Elementor compatibility

Tested with Elementor 4.4.2, WordPress 7.1.5 and PHP 8.0.30 on the GeneratePress theme. Elementor is optional; the export makes no changes when it is not active.

## What is verified

- Sections, columns and containers, including nested layouts.
- Global colors and fonts, and per-widget typography, color, spacing and background settings.
- Responsive visibility and per-device typography.
- Heading, text editor and button widgets.
- Elementor's generated `post-<id>.css` file, localized into the export.
- The Elementor frontend CSS and JS assets, localized like every other stylesheet and script.
- Header and footer templates built with Elementor.
- Lazy-loaded images and background images served from the media library.

The fixture check uses a page with a section, a column, a heading (42px, `#4f46e5`), a text widget and a button, on a `#0f172a` section background. The exported page keeps the computed styles and the button link at 390px, 768px and 1522px, with no horizontal overflow.

## Known limitations

- **Elementor Forms** need a hosted form endpoint. The export removes the form unless the forms integration is configured.
- **Popups, off-canvas panels and AJAX-driven widgets** need a server. They are exported as their initial HTML and do not open.
- **Dynamic tags** that fetch data over AJAX (related posts, query loops with load more, some WooCommerce widgets) keep their first render only.
- **Loop grids and post widgets** export the posts present at crawl time; pagination that needs AJAX is not followed.
- **WooCommerce widgets** export their current markup; the cart and checkout pages are not usable on a static host. See the WooCommerce guide.
- **Elementor's template library** is a WordPress admin feature and is not part of the exported site.

## Local fixture harness

```bash
wp plugin install elementor --activate
```

Create a page with Elementor data, for example:

```php
$id = wp_insert_post( array(
    'post_title'  => 'Elementor Fixture',
    'post_name'   => 'elementor-fixture',
    'post_status' => 'publish',
    'post_type'   => 'page',
) );

$data = array(
    array(
        'id'       => 'section1',
        'elType'   => 'section',
        'settings' => array( 'background_color' => '#0f172a' ),
        'elements' => array(
            array(
                'id'       => 'column1',
                'elType'   => 'column',
                'settings' => array( '_column_size' => 100 ),
                'elements' => array(
                    array(
                        'id'         => 'heading1',
                        'elType'     => 'widget',
                        'widgetType' => 'heading',
                        'settings'   => array(
                            'title'       => 'Elementor Fixture Heading',
                            'header_size' => 'h2',
                            'title_color' => '#4f46e5',
                        ),
                    ),
                ),
            ),
        ),
    ),
);

update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
update_post_meta( $id, '_elementor_edit_mode', 'builder' );
update_post_meta( $id, '_elementor_template_type', 'wp-page' );
update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
```

Then run an export and serve it:

```bash
wp aouwal-static-export run --batch=10 --format=json > export.json
php -S 127.0.0.1:8093 -t wp-content/uploads/aouwal-static-site-export/<job>/site
```

Open `/elementor-fixture/` and compare it with the live page at 390px, 768px and desktop width. The heading color, background color and button link must match.

## Notes

- Elementor 4.4.2 stores the active kit settings as an array. If an older or imported kit leaves a JSON string in `_elementor_page_settings`, Elementor itself fails before the export; fix the kit meta first.
- The exporter does not bundle Elementor. It only reads the rendered front end through the normal crawl, so no Elementor PHP runs on the static host.
