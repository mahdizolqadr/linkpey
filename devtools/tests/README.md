# LinkPey plugin tests (no WordPress needed)

`wp-stubs.php` simulates the WordPress functions the plugin uses (options, post meta, hooks,
WP-Cron, AJAX, HTTP) plus a fake LinkPey API and a WooCommerce product mock. It needs PHP with
the GD extension.

```bash
cd devtools/tests
php run-tests.php ../../repo        # settings, rules, auto send, WooCommerce, retry, bulk, uninstall
./ajax-tests.sh ../../repo          # AJAX handlers over a real HTTP request (php -S + curl)
```

Not a substitute for one real test on a WordPress + WooCommerce site before a release.
