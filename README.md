# Client Satisfaction Survey

This is a public, standalone copy of OME's evaluation questionnaire. Visitors do not need to register or sign in. It uses the same question wording, Office of Monitoring and Evaluation branding, and MySQL tables as the OME website. It does **not** expose the OME dashboard, reports, user management, or response-reading API.

## Upload to a separate InfinityFree website

1. Create or choose the new domain in the **same InfinityFree account** as the OME website.
2. Open that domain's `htdocs` directory in the InfinityFree file manager.
3. Upload **the contents** of this `client-satisfaction-survey` folder into that `htdocs` directory: `index.html`, `api.php`, `.htaccess`, `css/`, `js/`, `img/`, and `private/`. Keep the subfolder names unchanged. Do not replace the OME website's own files.
4. Ensure `private/config.php` was uploaded to the new website. The local folder contains an ignored copy of the OME database configuration; it is intentionally excluded from Git. If transferring via Git or another export that omits ignored files, copy `private/config.php` from the OME website's private folder into the new website's `private/` folder separately. Never put database credentials into `index.html`, JavaScript, or a publicly accessible folder.
5. Open `https://YOUR-NEW-DOMAIN/`. The new form's `api.php?action=form` should return only questionnaire metadata. Submit a test evaluation, then sign into the original OME website and verify that the response appears in its dashboard/reports. Remove the test response through authorized OME tools if needed.

Both websites use the database configured in the OME `private/config.php`. The new API writes to the existing `responses` and `respondent_details` tables and uses the same `pii_key` encryption format. There is no second database to import. The existing `login_attempts` table is also used to limit public submissions to ten per IP per hour; make sure the OME schema is installed. The new site does not need any change to OME's protected API.

For an initial test, you can instead upload the entire folder as `htdocs/client-satisfaction-survey/` inside the current OME website. In that arrangement, its API will automatically use the parent website's `private/config.php` if the local copy is absent. The form is then at `https://ome-dashboard.infinityfree.io/client-satisfaction-survey/`.

The questionnaire wording and office list are copied from `private/form.json` in the OME site. If OME changes those later, replace this site's `private/form.json` with the current version so the public and OME forms stay aligned.

## Safety notes

- The `private/` folder has its own `.htaccess` denying web access. Check that `https://YOUR-NEW-DOMAIN/private/form.json` and `https://YOUR-NEW-DOMAIN/private/config.php` are forbidden after upload.
- Use HTTPS only. The root `.htaccess` redirects ordinary HTTP requests to HTTPS.
- Do not upload this `README.md` if the host strips `.htaccess` files; the other files may still work, but private-file protection must be repaired first.
- If the form loads but submitting reports “Database is not configured,” the new domain's `private/config.php` is missing. If it reports a general save error, check the hosting PHP error log and the OME database schema.
