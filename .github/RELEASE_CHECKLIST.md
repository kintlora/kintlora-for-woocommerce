# Kintlora for WooCommerce release checklist

## Verify the release

- [ ] Match the plugin header, `KINTLORA_VERSION`, the stable tag in `readme.txt` and the Git tag. Preserve older changelog entries, compatibility requirements and regression tests.
- [ ] Check the [WordPress.org listing](https://wordpress.org/plugins/kintlora-for-woocommerce/) and inspect the [stable ZIP](https://downloads.wordpress.org/plugin/kintlora-for-woocommerce.latest-stable.zip). Confirm the packaged plugin version and stable tag.
- [ ] Publish the [GitHub release](https://github.com/kintlora/kintlora-for-woocommerce/releases) from the existing tag. Verify the Latest link and compare the installable ZIP with the WordPress.org download.

## Check public pages after publishing

- [ ] Check the visible version and JSON-LD `softwareVersion` on the [English](https://kintlora.com/products/woocommerce-returns) and [German](https://kintlora.com/de/products/woocommerce-returns) pages. Check both languages' guides and solution pages for outdated current-version claims.
- [ ] Check the [Playground blueprint](https://kintlora.com/blueprint.json), [short product summary](https://kintlora.com/llms.txt) and [full product summary](https://kintlora.com/llms-full.txt).
- [ ] Ask the support assistant for the current version and a changed feature. Check the answer against the release notes.
- [ ] Check the installed plugin and visible version on the [demo store](https://wp-demo.kintlora.com/). Verify the setup and deployment defaults separately.
- [ ] Review the WordPress.org screenshots for stale labels. Capture updated views with demo data and verify the images served by the directory.
- [ ] Record the date, version, release link and results for each channel in the tracking issue. List any pending updates.
