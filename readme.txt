=== Portava ===
Contributors: portava
Tags: events, community, portal, elementor, blocks
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your Portava portal's events, news and business directory on your own WordPress site. Server-rendered, cached and styled to match your theme.

== Description ==

Portava connects your WordPress site to your organisation's Portava portal and shows its public content in your pages. The content is real server-rendered HTML, so search engines index it on your own domain. There are no iframes and no loading spinners.

This release covers the Events, News and Business directory modules:

* `[portava_events]`, `[portava_news]` and `[portava_directory]` shortcodes with layout, columns, filter and display options.
* Category tabs. Add `tabs="yes"` (or switch on "Show category tabs" in the block or widget) and visitors see everything first, then pick a category, or an industry in the directory, to narrow the list. Switching is instant, with no page reload.
* Native Elementor widgets ("Portava events", "Portava news", "Portava directory") with content and style controls. They work with free Elementor, including inside the editor preview.
* Block editor (Gutenberg) blocks for all three, in their own "Portava" category, with live server-rendered previews and the same options. The block, the shortcode and the widget all render identical markup.
* Automatic caching. If Portava is briefly unreachable, the last fetched content keeps showing instead of an error.
* Card titles use your theme's text colour, as they do in your portal. The selected category tab picks up your portal's brand colour automatically. An accent colour chosen in a widget's Style tab, a block's settings or a shortcode attribute applies to both.
* schema.org Event and NewsArticle structured data (JSON-LD) for rich search results.
* News articles are hosted on your site. Content sync stores every published article in full as a "Portava News" post with its own page, rendered by your theme. Articles are indexed on your domain and appear in your sitemap and site search, with no link back to the portal. News is members-only inside the portal, so your website is where the public reads it.
* Event cards link to the event's page on your portal, where registration and payment take place. Directory cards link straight to each business's own website, with no Portava page in between.
* Content sync for page builders. Events, news and directory listings are kept as local WordPress post types ("Portava Events", "Portava News", "Portava Directory") that Elementor Pro's Loop Grid and JetEngine's Listing Grid can design over. Dates, venue, price, attendee counts and more are plain custom fields. Categories and industries are real taxonomies. Images are featured images.

= Usage =

`[portava_events limit="6" layout="grid" columns="3" category="" show_image="yes" show_date="yes" show_venue="yes" show_summary="yes"]`

`[portava_news limit="6" layout="grid" columns="3" category="" show_image="yes" show_date="yes" show_excerpt="yes"]`

`[portava_directory limit="12" layout="grid" columns="3" industry="" show_logo="yes" show_industry="yes" show_tagline="yes"]`

Add `tabs="yes"` to any of the three for category tabs above the list, for example `[portava_events tabs="yes"]`. The page opens on "All", and visitors pick a tab to narrow it down. `limit` sets how many show on each tab.

In Elementor, search for "Portava events", "Portava news" or "Portava directory". The widgets are in their own "Portava" category. In the block editor, the same three are blocks in a "Portava" category at the top of the inserter.

Markup can be customised by copying a file from the plugin's `templates/` directory into a `portava/` folder inside your theme.

= External services =

This plugin connects to the Portava platform (by default `https://app.portava.ai`, or the API base URL configured under Settings → Portava) to fetch your portal's published content and to check for plugin updates. The requests carry your embed API key and the query parameters. They never carry any data about your visitors. Only your WordPress server talks to Portava. See https://portava.ai for terms and privacy details.

== Installation ==

1. In your Portava portal, go to Admin → Settings → Integrations, enable the modules you want on your site (Events, News, Business directory) and generate an API key.
2. Upload and activate the plugin.
3. Go to Settings → Portava, paste the key, save, and use "Test connection" to verify.
4. For news, tick "Sync content into WordPress" on the same screen. Articles arrive as "Portava News" posts, each with its own page.
5. Add the `[portava_events]`, `[portava_news]` or `[portava_directory]` shortcode, block or Elementor widget to any page.

== Frequently Asked Questions ==

= Does it work with free Elementor? =

Yes. The widget renders server-side like any native Elementor widget; Elementor Pro is not required.

= Does it work with the block editor? =

Yes. Search the inserter for "Portava". Events, news and directory each have a block with a live preview, and the sidebar has the same layout and display options as the shortcode.

= How fresh is the content? =

Fetched content is cached for 10 minutes by default (configurable under Settings → Portava → Advanced). Together with Portava's own short cache, changes can take up to about 15 minutes to appear. "Flush cached content" forces a refresh.

= Is any visitor data sent to Portava? =

No. Only your WordPress server talks to Portava, authenticated by your portal's API key.

= Can visitors filter by category? =

Yes. Switch on category tabs: `tabs="yes"` on the shortcode, or "Show category tabs" ("Show industry tabs" for the directory) in the block or Elementor widget. A row of tabs appears above the list, built from the categories your portal's content actually uses, most-used first. The first five get a tab each and the rest go in a "More" menu. The page opens on "All", and choosing a tab narrows the list straight away, without reloading the page. `limit` applies to each tab, so `limit="6"` shows up to six events in every category.

The tabs cover the next 100 events, the latest 100 articles, or the first 100 businesses A to Z. The `portava_tabs_pool_size` filter changes that number (up to 200). Tabs are not shown when a single category or industry is already set, or when the content uses only one category.

If your theme has its own copy of a list template (such as `portava/events-grid.php`) made before version 0.5.0, the tabs stay off for that list until the copy is updated. Each card now goes through `Portava_Tabs::wrap()`.

= Can I design my own card layouts? =

Yes, in three ways. The widgets' Style controls cover colours, columns, radius and typography. For different markup, copy any file from the plugin's `templates/` directory into a `portava/` folder inside your theme and edit it. Cards are escaped with `wp_kses()` when they are printed, which allows ordinary post markup; if your copy prints anything more, add it with the `portava_allowed_html` filter. For fully visual design, switch on content sync (see below) and design over the synced post types with Elementor Pro's Loop Grid or JetEngine's Listing Grid.

= Can Elementor Pro's Loop Grid or JetEngine loop over my portal's content? =

Yes. Enable "Content sync" under Settings → Portava. The plugin then keeps your portal's events, news and directory listings as local post types, refreshed on a schedule. Every card detail is a plain custom field (`portava_date_day`, `portava_price_display`, `portava_attendees_display`, `portava_location_display` and more), categories and industries are taxonomies, and images are featured images.

Build a Loop Grid card from the Featured Image, Post Title and Custom Field dynamic tags. Order events by date with the built-in "Order By: Date" (the event's start is the post date), or use Query ID `portava_events_by_start`. In JetEngine, a Listing over the post type replaces the REST-source approach, with local queries, real pagination, and JetSmartFilters against local fields.

= Where do news articles live? =

On your site. News is members-only inside the portal, so the plugin's content sync brings every published article across in full as a "Portava News" post. Each has its own page at `/portava-news/{slug}/` (change the base with the `portava_news_rewrite_slug` filter), rendered by your theme's normal single-post template. You can also design a template for the "Portava News" post type with Elementor Pro's Theme Builder or the Site Editor.

The `[portava_news]` shortcode, block and widget list these posts and link to these pages, so content sync must be on for news to show. Pictures inside an article are served from your portal's public image address. The featured image is downloaded into your media library.

= Will the synced copies hurt my SEO? =

No. News posts are the real article and are meant to be indexed on your domain, including in your sitemap and site search. Event and directory posts hold only the teaser from the portal's feed. Their pages never render (they redirect to the portal page or the business's own site), they carry noindex, and they are excluded from search and sitemaps. Search engines only see your designed pages, your news articles, and the event pages on your portal.

= What happens when something is unpublished or hidden on the portal? =

The next sync moves its local copy to the trash, so nothing is lost if it comes back. Switching a whole module off in the portal clears that module's local posts the same way. Turning sync off in WordPress only stops updates. Use "Remove synced content" to remove everything.

== Screenshots ==

1. Events grid with category tabs, server-rendered in your theme's type and colours.
2. News grid with photograph-led cards.
3. Business directory with identity-led cards linking to each business's own website.
4. The settings screen when connected, showing the portal name and its modules.
5. The settings screen before connecting, with setup steps.
6. The blocks in the editor with live previews.

== Upgrade Notice ==

= 0.3.0 =
News now lives on your site. Synced "Portava News" posts carry the full article and have their own page, and the news shortcode, block and widget list those posts. Content sync must be on. Nothing links back to the portal for news any more.

= 0.2.2 =
Fixes 404s on synced-content links after updating (rewrite rules now rebuild themselves on upgrade), and puts the full page-builder field reference on the Settings → Portava screen.

= 0.2.1 =
Synced images now download in the background until they are all done. You no longer need to wait for the sync schedule, or click Sync now, for directory logos and event banners to fill in.

= 0.2.0 =
Adds optional content sync so Elementor Pro Loop Grid and JetEngine Listing Grid can design over your portal's events, news and directory. Off by default; enable under Settings → Portava.

= 0.1.0 =
First release.

== Changelog ==

= 0.5.3 =
* Tested with WordPress 7.2. No other changes.

= 0.5.2 =
* Security hardening from WordPress.org plugin review. All rendered output is now escaped where it is printed: cards and listings through `wp_kses()` with the plugin's own allowed-HTML list (`Portava_Kses::allowed_html()`, extendable with the `portava_allowed_html` filter), attributes through `esc_attr()`, and the Elementor widgets' structured data through `wp_print_inline_script_tag()`. Pages render exactly as before.
* Translations are no longer loaded by the plugin itself. WordPress loads them for the `portava` text domain automatically.
* Redirects from synced event and business pages to their canonical pages now use `wp_safe_redirect()`, allowing only that page's own host.
* The template loader now passes each template its variables by name.

= 0.5.1 =
* Tested with WordPress 7.1.
* The plugin header no longer repeats the author's web address as the plugin's own address. WordPress.org requires the two to differ.
* Translation template (`languages/portava.pot`) refreshed with every string added since 0.3.0, including the join form and category tabs.

= 0.5.0 =
* New: category tabs for events, news and the business directory. `tabs="yes"` on the shortcode, or "Show category tabs" in the block and the Elementor widget. The list opens on "All", and visitors pick a category (an industry in the directory) to narrow it instantly, with no page reload. Tabs are built from the categories in use, most-used first, with any beyond five in a "More" menu. On narrow screens the row scrolls sideways. The selected tab uses the same accent colour as the card titles.
* Changed: card titles now use your theme's text colour, as card titles do in the portal, instead of the portal's brand colour. The brand colour marks the selected category tab. An accent you set yourself (`accent="…"`, the block's accent colour, or the Elementor Style tab) still colours titles.
* The list templates (`events-grid.php` and the rest) now pass each card through `Portava_Tabs::wrap()`. With tabs off the output is unchanged. A theme copy of a list template made before this version keeps working, but its tabs stay off until the copy is updated.

= 0.4.0 =
* New `[portava_join]` shortcode and "Portava join form" block: your join form on your own site, where your Portava plan includes one. New members choose a membership, enter their details and pay, then return to your site. `membership="…"` opens on one membership; `billing="annual"` or `"monthly"` fixes the billing.

= 0.3.0 =
* News articles are hosted on your site. Content sync now stores every published article in full as a "Portava News" post (the portal renders its body to HTML and `wp_kses_post` applies on save). Its page renders through your theme and is indexable, in the sitemap and in site search. The `portava_news_rewrite_slug` filter changes the URL base.
* The `[portava_news]` shortcode, the news block and the Elementor news widget now list the synced posts and link to their pages on this site, instead of fetching teasers that linked to the portal. Content sync must be on for news to show; administrators see a note on the page when it is not.
* An article's video link (YouTube or Vimeo) syncs too, as `portava_video_url` and at the top of the post content, where WordPress embeds the player on the article page.
* Removed: the `portava_url` field on news posts (nothing links back to the portal; use Post URL). Events keep theirs.
* The sync rewrites every news post once after this update (mapping schema bump).

= 0.2.2 =
* Fixed: synced post links (such as /portava-news/…/) returned 404 on sites that received the sync through a plugin update, because updates do not rebuild rewrite rules the way activation does. The rules now rebuild themselves once per version change, on the first request after any update.
* New: "Build cards with these fields" on Settings → Portava. This is the complete Elementor and JetEngine field reference for all three synced post types, with examples and notes for each key. It is generated from the same map the sync registers its fields from.

= 0.2.1 =
* Synced images now finish downloading on their own. After any sync, a background follow-up keeps downloading queued logos and banners in short batches until the backlog is empty. A new portal with 150 images completes in minutes, unattended, instead of 10 images per scheduled run.
* "Sync now" downloads the first batch of images before returning, and the settings status line shows how many are still queued.
* Images that keep failing stop retrying after five attempts, until the portal serves a different file. SVG files are refused immediately with a hint, because WordPress does not accept SVG uploads. Upload those logos again as PNG or JPG in the portal.

= 0.2.0 =
* Content sync (optional, off by default). Local "Portava Events", "Portava News" and "Portava Directory" post types are kept in step with your portal on a schedule, for Elementor Pro Loop Grid, JetEngine Listing Grid and any other tool that designs over post types.
* Card-ready custom fields on every synced post (dates, times, venue, price, attendee counts, links), categories/types/industries as taxonomies, images as featured images.
* Safe for SEO. Synced pages never render (they redirect to the portal page with a 301), carry noindex, and stay out of search results and sitemaps.
* Deletions and visibility changes carry across. Items hidden or unpublished on the portal are trashed locally on the next sync. A module switched off in the portal empties its local posts.
* Sync controls under Settings → Portava: interval, status line, "Sync now" and "Remove synced content".
* Events feed now shows a "from" price and live attendee counts on cards. Only public pricing is shown; member pricing never leaves the portal.
* The plugin now honours the API's Retry-After header when rate limited.

= 0.1.0 =
* Initial release: events shortcode, native Elementor events widget, transient caching with stale fallback, settings screen with connection test, self-hosted update checker.
* Branded settings screen: connection status with the portal name and its modules, setup steps when no key is saved, and a link to portava.ai for sites without a portal yet.
* Block editor blocks for events, news and the directory, with server-rendered previews.
* Translation template (`languages/portava.pot`).
* News module: `[portava_news]` shortcode, "Portava news" Elementor widget, schema.org NewsArticle JSON-LD.
* Business directory module: `[portava_directory]` shortcode, "Portava directory" Elementor widget; cards link out to each business's own website.
