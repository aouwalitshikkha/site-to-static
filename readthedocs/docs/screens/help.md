# Help

The **Help** tab collects the server rules, a hosting walkthrough and setup notes for the exported site, ready to copy.

![The Help tab](../images/help.png)

*The Help tab: copyable Apache and nginx server rules, the Cloudflare Pages via GitHub guide and the hosting notes.*

## Server rules for Apache and nginx

The top card holds the two rulesets for hosting the export on a normal Apache or nginx server. The Apache file is also written into the ZIP when **Apache .htaccess file** is enabled in Settings; nginx ignores `.htaccess`, so use the nginx snippet instead.

| Block | What it contains |
|---|---|
| **Apache .htaccess** | Static export server rules: `DirectoryIndex index.html`, `ErrorDocument 404 /404.html`, the uploads rewrite, compression and cache headers, and a dotfile deny rule. |
| **Copy Apache rules** | Copies the `.htaccess` text to the clipboard. |
| **nginx** | The equivalent `location /` block with `try_files`, the uploads rewrite, `error_page 404 /404.html`, gzip static and cache rules. |
| **Copy nginx rules** | Copies the nginx snippet to the clipboard. |

The note under the nginx block explains that the snippet assumes the export is the document root. For a subdirectory install, adjust the `try_files` path to match the Public URL; the 404 and uploads paths already follow it.

## Deploy to Cloudflare Pages via GitHub

A step-by-step walkthrough for a Git-based Cloudflare Pages deployment:

1. Download the export and unzip it into a new folder.
2. Create a GitHub repository and push the files. The copyable commands are:

   ```bash
   # from inside the folder where you unzipped the export
   git init
   git add .
   git commit -m "Initial static export"
   git branch -M main
   git remote add origin https://github.com/USERNAME/REPO.git
   git push -u origin main
   ```

3. Connect the repository to Cloudflare Pages: dashboard → Workers & Pages → Create → Pages → Connect to Git, select the repository, leave the build command blank, set the build output directory to `/` (the repository root), and click Save and Deploy.
4. Every future push redeploys automatically.

## Hosting notes

- When enabled in Settings, the export includes a `_redirects` file (Cloudflare Pages) and a `_headers` file for caching. Query-string URLs such as `/?p=123` cannot be redirected by Cloudflare Pages; use path-based URLs going forward.
- Export files are stored in a subdirectory of your uploads folder, protected from browsing with an `index.php` file and, on Apache, a `.htaccess` deny rule. The ZIP is downloadable only through the signed link on the Export tab, which expires and stops working when the job is pruned.

## Related

- **Settings → Paths** and **Generated files** for `_headers`, `.htaccess`, redirects and the 404 page.
- **Deploy** for the built-in GitHub, Cloudflare Pages and Netlify targets that do not need a manual push.
