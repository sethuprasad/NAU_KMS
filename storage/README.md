# storage/

Application-level runtime/working directory — outside `vendor/` and
outside the web-servable document areas that already have their own
`.htaccess` deny rules.

## storage/tmp/mpdf/

mPDF's working directory, configured via the `MPDF_TEMP_DIR` constant in
`app/Config/config.php` (overridable via the `MPDF_TEMP_DIR` env var). See
`app/Helpers/ReportExport.php`'s `ensureMpdfTempDir()` for the auto-create /
writability-check logic — this fixes the "Temporary files directory ... is
not writable" error that occurred when mPDF fell back to its default
`vendor/mpdf/mpdf/tmp` path.

This directory (and its `.htaccess`) should be writable by whichever user
your web server / PHP process runs as:

- **Linux/production:** `chmod 775 storage/tmp/mpdf` (or `chown` it to the
  web server user, e.g. `www-data`).
- **Windows/XAMPP (local dev):** right-click the `storage` folder →
  Properties → Security → grant your user (or "Everyone", for local dev
  only — never in production) Write permission.

If this directory doesn't exist at all, the app creates it automatically
on the first PDF export — this is only needed if you want it pre-created
or your environment doesn't allow the web server to create directories.
