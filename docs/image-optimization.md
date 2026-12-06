# Image optimization

The export copies media byte-for-byte by default. Settings > Cleanup & output > Image optimization can re-encode JPEG and PNG files or write WebP siblings. It is off by default.

## Modes

| Mode | Behaviour |
|---|---|
| Off | Exact current behavior. Files are byte-identical and no editor is called. |
| Compress | Re-encodes JPEG/PNG in place at the chosen quality, keeping the file name and format. If the result is not smaller, the original is kept. |
| WebP | Writes a `.webp` sibling and rewrites `img`, `srcset` and `picture` references to it. The original stays in the export for CSS and older browsers. |

Quality is 30-100 and defaults to 82. Files larger than **Largest file (MB)** (default 10) are skipped. **Time budget per request** (default 20 seconds) stops further conversions in that request when the deadline or 80% of the PHP memory limit is reached; the next request continues.

## WordPress-native editor

Conversion uses `wp_get_image_editor()`, so:

- GD and Imagick both work through the same interface.
- Quality delegates to the active editor.
- WebP support is checked with `wp_image_editor_supports()`.

If no editor is available, or the editor cannot write WebP, the file is skipped and the reason appears in the export report. The export continues.

## What is skipped

- SVG, GIF (including animated GIF), PDF, video and audio.
- Files already in WebP format.
- Files above the size limit.
- Files where the re-encoded result is not smaller.
- Files stopped by the time or memory budget.

Images are never upscaled. No resize step exists in this version.

## WebP references

Only files that actually produced a `.webp` sibling are rewritten. The rewrite happens before packaging and covers:

- `<img src>` and `data-src` values that already point at the local file;
- `srcset` and `data-srcset` candidate URLs;
- `<picture><source srcset>` and its fallback `<img>`.

`alt`, `width`, `height`, `sizes` and `loading` are not touched. Gzip sidecars are regenerated after the rewrite.

The original JPEG/PNG stays in the export. This keeps CSS `url()` references and very old browsers working, at the cost of a larger ZIP. CSS images are not converted in this version.

## AVIF

AVIF is not offered as a target. WordPress and the server must both support it, and support is still uneven across Imagick/GD builds. WebP is the portable option.

## Changed-only exports

`image_optimization`, `image_quality`, `image_max_mb` and `image_budget` are part of the changed-only signature. Changing any of them forces a full export, so an existing export cannot silently keep the old format or quality.

## Reporting

The final log and the Export screen report:

- files converted;
- original bytes and new bytes, with the percentage saved;
- files skipped and the reasons (format, size, editor, WebP support, larger result, budget);
- a separate line when the time or memory budget stopped the step.

## Requirements

The server needs GD or Imagick with JPEG and PNG support. WebP additionally needs the editor's WebP writer. Nothing else is required.
