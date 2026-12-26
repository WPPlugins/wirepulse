=== WirePulse ===
Contributors: hwdevops
Tags: performance, benchmark, telemetry, autoload, speed
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live performance telemetry, wp_options autoload inspector, 1-click optimizations, and a 15-second host stress benchmark for WordPress & WooCommerce.

== Description ==

Page-cache plugins hide slow hosting on your homepage while WooCommerce carts, checkouts, and wp-admin crawl at 2-4 seconds.

**WirePulse** brings a zero-bloat, hardware-telemetry cockpit straight into wp-admin so store owners, developers, and agencies can pinpoint the real bottleneck in 10 seconds on any host:

* **Live Telemetry Gauges:** Uncached PHP TTFB (ms), Object Cache / Redis status, and `wp_options` autoload weight (KB).
* **Autoload Inspector:** Lists the heaviest autoloaded rows in `wp_options` so you can spot orphaned plugin bloat instantly.
* **1-Click Safe Optimizations (Works on Any Host):** Dequeue WooCommerce cart fragments on non-cart pages, tame WordPress Heartbeat API, disable legacy emoji/embed overhead, and prune expired transients safely.
* **15-Second Host Stress Benchmark:** Tests PHP CPU ops, MariaDB SQL latency, Disk I/O, and uncached loopback TTFB to calculate your **WireScore (0-100)**.
* **Shareable Telemetry Scorecard (PNG):** Export a sleek dark-obsidian 1200x630 PNG scorecard for Slack, X, Reddit, or client updates in one click.

Zero frontend CSS/JS bloat. 100% open source. Built by the Hostwire Engineering Team (https://hostwire.com/tools/wirepulse).

== Installation ==

1. Upload `wirepulse.zip` in WordPress Admin under **Plugins -> Add New -> Upload Plugin**.
2. Activate **WirePulse**.
3. Open **WirePulse** in your wp-admin sidebar to inspect live telemetry and run your first 15-second benchmark.

== Screenshots ==

1. Live Origin & Store Telemetry Cockpit showing real uncached PHP TTFB, Redis object cache status, WooCommerce HPOS detection, and heaviest autoloaded `wp_options` rows.

== Changelog ==

= 1.1.9 =
* Moved admin CSS and JavaScript to external files loaded via `wp_enqueue_style()`, `wp_enqueue_script()`, and `wp_add_inline_script()` on `admin_enqueue_scripts`.
* Updated plugin contributor username to `hwdevops`.

= 1.1.7 =
* WordPress.org Plugin Check compliance: streamlined plugin slug to `wirepulse`, updated `Tested up to: 7.2`, switched temp file cleanup to `wp_delete_file()`, hardened output escaping, and removed custom remote updater hooks in favor of native WordPress.org updates.

= 1.0.0 =
* Initial public release with Live Telemetry Gauges, Autoload Inspector, 1-Click Safe Optimizations, 15-Second Host Stress Benchmark, and PNG Scorecard Export.
