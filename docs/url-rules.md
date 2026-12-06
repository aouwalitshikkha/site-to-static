# URL rules

URL rules decide which discovered URLs enter the export. They live in Settings > Assets & URLs > URL rules, one rule per line, in priority order.

```
include contains /private/kept/
exclude prefix /private/
exclude query utm_*
exclude ext .pdf
exclude regex #^/tag/draft/#i
exclude host cdn.example.com
```

The first matching rule wins. A URL that matches no rule is exported. That order is what makes an exception possible: put the `include contains` line above the `exclude prefix` line, or the broader exclude wins first.

## Format

`<action> <type> <value>`

- `action`: `include` or `exclude`.
- `type`: one of the types below.
- `value`: the pattern. It can contain spaces; the rest of the line is the value.

Empty lines and lines starting with `#` are ignored. Up to 500 rules are stored. An invalid line is skipped with a settings notice that names the line number, and an invalid regular expression is skipped the same way.

## Types

| Type | Matches | Example |
|---|---|---|
| `exact` | One path or full URL, with or without the trailing slash. | `exclude exact /about/` |
| `prefix` | Every path under a folder. | `exclude prefix /private/` |
| `glob` | A path pattern. `*` matches any run, `?` one character. | `exclude glob /docs/draft-*` |
| `regex` | A full PCRE expression with delimiters, tested against the path and the full URL. | `exclude regex #^/tag/#i` |
| `query` | A query key glob, a bare key, or `key=value`. | `exclude query utm_*`, `exclude query replytocom` |
| `host` | A hostname, exact or with a leading `*.` wildcard. | `exclude host *.cdn.example.com` |
| `ext` | A file extension, with or without the dot. | `exclude ext .pdf` |
| `contains` | A plain substring of the path or the full URL. | `include contains /kept/` |

Paths are site-relative: on a subfolder install at `/blog/`, a rule `prefix /docs/` matches `https://example.com/blog/docs/`. A full URL value is compared as written.

## Legacy settings

The old Additional URLs and Exclude URLs boxes keep working:

- Each additional URL becomes `include exact <url>`.
- Each exclude pattern becomes `exclude regex <pattern>` when it is wrapped in slashes, otherwise `exclude contains <pattern>`.

When no rule text is stored, the legacy values are converted on the fly at export time. The first save of the URL rules box writes the conversion into the rules field. An explicit rule list always wins. If you clear the rules but the legacy boxes still hold values, the conversion is applied again, so clear the legacy boxes too when you move fully to rules.

## Where rules apply

Rules run in `AOUWAL_URL_Discovery` before a URL reaches the queue. That covers posts, pages, custom post types, attachments, taxonomy, author and date archives, feeds, pagination, the home page, the posts page and additional URLs.

Because an excluded URL never enters the queue:

- it is not fetched or written;
- it is absent from `sitemap.xml`;
- it is absent from `llms.txt`;
- it is not counted as a failed item.

The rules do not touch assets discovered from an exported page. Excluding a page removes that page; an asset that another page still references is kept.

## Counts

Each run stores a summary on the job:

- included URLs;
- excluded URLs;
- duplicate URLs removed by the queue's unique key;
- a per-rule count of removed URLs.

The final export log and the settings summary show them, for example:

```
URL rules: 128 included, 17 excluded, 2 duplicate(s). exclude prefix /category/ (17)
```

## Test box

Paste a URL in **Test rules** and the box reports:

- `Excluded by rule 3: exclude prefix /private/`, or
- `Included by rule 1: include contains /private/kept/`, or
- `Included: no rule matched this URL.`

The test uses the text currently in the box, including unsaved edits. The server parses it with the same engine as discovery, so the answer matches the next export.

## Query strings and pagination

The writer maps a URL to `path/index.html` and drops the query string. Rules are the safe way to remove query variants: a `query` rule runs during discovery, so `?utm_source=` or `?replytocom=` never reaches the writer and cannot overwrite a clean page.

Pagination is only generated when the site uses pretty permalinks. With plain permalinks (`?p=123`), the writer would map every `?paged=N` to the same file, so discovery returns no home pagination at all. Date and feed links are also removed from exported pages when those archive types are turned off, matching the discovery setting.

## Minimal example

Exclude a private folder, remove tracking parameters and draft tags, keep one page inside the private folder, and skip PDFs:

```
include exact /private/public-guide/
exclude prefix /private/
exclude query utm_*
exclude regex #^/tag/draft-#i
exclude ext .pdf
```
