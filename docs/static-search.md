# Static search

Static search adds an offline index and a small search box to the exported site. It is off by default and needs no external service.

Enable it in Settings > Cleanup & output > Static search and set an index size limit (1-50 MB, default 5).

## What the export writes

- `search-index.json` at the export root.
- `assets/aouwal-search.js` and `assets/aouwal-search.css`, copied from the plugin.
- A search box and two local asset tags in every exported HTML page.

No CDN, no external request, no runtime dependency. The script uses `fetch` against the local index and plain DOM APIs.

## Index content

Each entry contains:

- `url`: site-root-relative URL, for example `/about/`;
- `title` from `<title>`;
- `excerpt` from the meta description or the first 200 characters of body text;
- `headings`: up to 10 `h1`-`h3` values;
- `text`: up to 1500 characters of body text.

Script, style, SVG, navigation, footer, header and form content are removed before the text is extracted.

Only exported pages enter the index. URL rules, excluded post types, drafts and unpublished content are already absent from the job queue, so they are absent from the index too. Feeds and non-HTML files are skipped.

## Search box

When `strip_search` is on, the first removed search form is replaced in place with the search box. If a page has no search form, the box is appended to `<body>`. With `strip_search` off, the theme form is left alone and the box is appended.

The script:

- loads the index on first focus, not on page load;
- matches every word in the query against title, headings and text;
- ranks title matches above headings, and headings above body text;
- shows up to 10 results with title and excerpt;
- reports "No results" or the index truncation state.

## Size cap

The exporter stops adding pages when the index reaches the configured limit and sets `"truncated": true`. The export still finishes with a valid JSON index and a log notice. If the encoded JSON is still over the limit, entries are removed until it fits.

Rows are read in bounded database chunks and entries are written to a temporary file as they are built, so peak memory does not grow with the number of pages.

A large site therefore gets a partial index instead of a failed export.

## Changed-only exports

`static_search` and `search_index_max_mb` are part of the changed-only signature. Changing either forces a full export so the index cannot keep pages from an old configuration.

## Static mode and hosting

`search-index.json` and the two local assets are ordinary files in the export and the ZIP. Static mode serves them like any other file. On a static host, no server-side configuration is needed. If `gzip_static` is on, the index also gets a `.gz` sidecar.

## Limits

- The index is plain JSON, not compressed in transit unless the host enables gzip.
- Search is client-side and matches whole words as substrings; there is no stemming or fuzzy matching.
- Very large sites should raise the index limit or accept a partial index.
- Algolia or Fuse.js can be added later as an optional backend; this version has no external dependency.

## Pagefind instead

Pagefind is an alternative engine with a smaller compressed index. Install
the binary, then select Pagefind in Settings > Cleanup & output > Search. The
two engines are mutually exclusive: enabling one turns the other off. See
[pagefind.md](pagefind.md) for requirements, the CLI command and CI examples.
