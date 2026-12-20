<?php
/**
 * AngResham — where is this copy of the site running?
 *
 *  'mode' => 'auto'         localhost / 127.0.0.1 / *.test = development, anything else = production  (recommended)
 *            'production'   force live behaviour (errors hidden + logged, HTTPS enforced, secure cookies)
 *            'development'  force developer behaviour (errors shown on screen) — never on the live server
 *
 *  'force_https' => true    on the live site every http:// request is redirected to https://.
 *                           Your hosting must have an SSL certificate (most give a free one — "AutoSSL" / Let's Encrypt).
 *                           Set to false ONLY for a short test before SSL is installed.
 *
 *  'site_url' => ''         the live site's fixed address, e.g. 'https://www.angresham.com', used in emails,
 *                           Google links and the sitemap. Leave '' to use Admin → Settings → Website → Website
 *                           address (it fills itself in when an admin first opens the panel on the real domain).
 *
 *  'uploads_copy' => 'auto' a spare copy of every uploaded photo and video, so an update of the site can never lose
 *                           them. 'auto' = on the live site, in "angresham-uploads" next to the website folder (nothing
 *                           on a local copy); or a full folder path of your own; or false to switch it off.
 *
 *  'csp_strict' => false    false: inline scripts are still allowed; the strict rule only reports what it would block
 *                           (Admin → Launch checklist shows the reports). Set to true once the site has run live for
 *                           a week or two with no reports — then injected scripts can no longer run at all.
 */
return [
    'mode'         => 'auto',
    'force_https'  => true,
    'site_url'     => '',
    'uploads_copy' => 'auto',
    'csp_strict'   => false,
];
