# Pagefind search

Pagefind is an optional search engine for the exported site. It builds a
compressed static index with a small Rust binary, then serves search from
plain files with no PHP and no external request.

The plugin does not bundle Pagefind. You install the binary on the server or
run it in CI after an export.

## Requirements

- The `pagefind` binary, version 1.x or newer, reachable by the web server
  user.
- PHP `proc_open` enabled. Some hosts disable process functions; the export
  still finishes and the log explains that Pagefind was skipped.

Install it once on the server:

```bash
npm install -g pagefind
pagefind --version
```

On a host without Node, download the release binary from the Pagefind
releases page and enter its absolute path in the settings.

## Enable it

Settings > Cleanup & output > Search:

1. Select **Pagefind**.
2. Enter the binary name (`pagefind`) or an absolute path.
3. Set a time limit. The default is 120 seconds; the range is 10 to 600.
4. Save.

The built-in JSON index and Pagefind are mutually exclusive. Selecting one
turns the other off.

## What the export does

1. The crawler writes the pages as usual.
2. The finalize stage runs `pagefind --site <export> --glob "**/*.html"`.
3. Pagefind writes `pagefind/` inside the export with the index, the UI
   script, the UI stylesheet and the fragment files.
4. Every exported page gets a search container, `pagefind/pagefind-ui.css`,
   `pagefind/pagefind-ui.js` and a small initializer.
5. The ZIP is built after the index, so the bundle is included.

The 404 page is marked `data-pagefind-ignore`, so it is not searchable. Only
pages that were exported are indexed, which means URL rules, excluded post
types, drafts and private content never reach the index.

## When the binary is missing

The export does not fail. The pages are written normally, the finalize stage
adds a notice such as:

> Pagefind is enabled, but the binary "pagefind" was not found. Install it on
> the server or set an absolute path in Settings > Cleanup & output. The
> export finished without a search index.

The search UI is only injected when the binary is found, so a missing binary
does not leave broken asset references in the pages.

## Build it later with WP-CLI

The binary can run outside the export request, which is useful in CI:

```bash
wp aouwal-static-export run --batch=20
wp aouwal-static-export pagefind
```

`pagefind` indexes the newest finished export. Pass a job ID to target a
specific one:

```bash
wp aouwal-static-export pagefind 0123456789abcdef0123
```

The command exits 1 when the binary is missing or the build fails.

## CI example

```yaml
- run: wp aouwal-static-export run --batch=20 --format=json
- run: npx pagefind --site wp-content/uploads/aouwal-static-site-export/*/site
- run: npx wrangler pages deploy wp-content/uploads/aouwal-static-site-export/*/site
```

Use the export path your job reports, or pass an absolute `--output-dir` to
`run` and index that folder.

## Security and scope

- The binary path comes from an administrator setting and every argument is
  escaped.
- Pagefind runs with the same permissions as PHP, inside the export folder.
- Nothing is downloaded at runtime. The UI reads the local `pagefind/` folder.
- The plugin never writes to the WordPress database during the build.

## Limitations

- Pagefind is a separate dependency; the plugin ZIP stays free of binaries
  and Node packages.
- The index is rebuilt from scratch on every export that runs Pagefind.
- A very large site may need a higher time limit or an out-of-band CLI build.
