=== AriLinks ===
Contributors: arihub
Tags: internal links, seo, automatic links, orphan pages, link building
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn keywords into internal links across your site, generate them from titles and SEO focus keywords, and find the orphan pages nothing links to.

== Description ==

Internal links tell search engines which of your pages matter and help visitors find their next read. Adding them by hand stops working once a site has more than a few dozen posts. AriLinks does it for you, and shows you where links are still missing.

**Start from a clear overview**

AriLinks opens on an overview of your site's internal links: active keywords, automatic links placed, pages in the report and orphan pages, followed by a short list of next steps built from your real data. Paused links to review, very common keywords that link almost everywhere, keywords that link nowhere, orphan pages and links you can move from another plugin each come with a one-click action.

**Link keywords to pages, once**

Enter a keyword and pick the page it should point to. AriLinks links that keyword wherever it appears in your content. While you type, it shows how many other pages mention the keyword, so you never save a link that cannot appear anywhere. Choose the page from your site rather than typing a URL, and the link keeps working when the page's address changes. It also pauses while the page is a draft, private, password protected or in the trash, so visitors never land on a missing page.

**Generate links from what you already have**

Use your post titles, or the focus keywords you set in AriSEO, Yoast SEO, Rank Math, SEOPress or All in One SEO, to create links in bulk. Every suggestion shows how many pages mention it; keywords found nowhere else are left unticked. You see every suggestion first, can edit the keyword, and decide which ones to create.

**Find orphan pages**

The link report scans your published content and shows, for every page, how many internal links point to it and how many it gives. It keeps itself up to date: when you change links or settings, AriLinks rescans in the background. Orphan pages (pages with no internal links pointing to them) are flagged, with a one-click way to give them a keyword. The same numbers appear in a Links column in your post list.

**Set keywords while you write**

The AriLinks panel in the block editor sidebar lets you enter the words that should link to the page you are writing, shows straight away how many other pages mention them, switches automatic links off for that page, and shows its link counts. The classic editor gets the same in a box.

**Fix orphan pages in one click**

For every page nothing links to, the link report suggests keywords taken from its title and SEO focus keyword that other pages already use, with how many pages mention each. One click creates the link.

**No silent conflicts**

AriLinks warns when two links use the same keyword for pages in the same language (only the older one can appear) and when one keyword sits inside another. On multilingual sites the same keyword can point to the right page in each language.

**Safe by design**

* Only plain text is linked. Existing links, buttons, navigation, scripts, forms and media are never touched.
* Headings, code and image captions are skipped by default; quotes, tables, list items and bold text can be skipped too.
* Skip any element by CSS class, or wrap a passage in `[arilinks_skip]…[/arilinks_skip]`.
* Works with special characters: R&D, Tom's guide with curly quotes, and non-breaking spaces all match.
* Never links a page to itself, and links to each target only once per page if you want.
* Blacklist phrases that must never become links.

**Everything else you need**

* Keyword variants (shoe, shoes, jogging shoes) for one target, with anchor text that varies from page to page
* Keywords that link nowhere get suggestions: other wordings your pages really use (plural or singular, with or without a hyphen, "&" or "and", "WordPress SEO" for "SEO for WordPress", acronyms like CRO), each with its page count and a one-click "add as variant"
* Broken internal links: links in your content to pages of yours that are in the trash, drafts, private or scheduled are listed with a fix button
* Limits per keyword and per page, case-sensitive matching, nofollow and new tab per link
* Restrict a link to chosen content types or to specific pages, picked by searching their titles
* CSV import and export for bulk work and moving between sites
* Multilingual sites: on AriLanguages, Polylang and WPML, links only connect pages in the same language
* Click statistics: totals, clicks per day and top links. Only daily totals are stored, with no cookies, no visitor profiles and no IP addresses. Known bots are ignored.
* Works with block themes, classic themes and page caching
* Developer hooks: `arilinks_rule_applies`, `arilinks_link_attributes`, `arilinks_is_allowed`, `arilinks_pre_filter`, `arilinks_editor_keywords_cap`, `arilinks_link_redirects`, `arilinks_idea_max_reach`, `arilinks_stock_phrases`

**AriLinks Pro (in development)**

Category and tag conditions, a silo mode that links only within a category, WooCommerce, ACF and page builder content, and cached output for very large sites. Follow [arihub.com](https://www.arihub.com/arilinks/) for the launch.

== Installation ==

1. Upload the `arilinks` folder to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate the plugin.
3. Open **AriLinks → Link report** and run your first scan to see which pages need links.
4. Use **Generate** to create links from your titles or focus keywords, or **Add link** to create one by hand.

== Frequently Asked Questions ==

= Will it break my existing links or headings? =
No. Only plain text between HTML tags is changed. Existing links, buttons, navigation, scripts and form fields are always skipped, and headings and code are skipped by default.

= How do I stop a keyword from being linked in one place? =
Wrap the text in `[arilinks_skip]...[/arilinks_skip]`, add the CSS class `no-arilinks` to the block, switch linking off for the page in the AriLinks box in the editor, or add the phrase to the blacklist.

= What happens if I change a page's address or unpublish it? =
Links that point to a page chosen from your site follow the new address automatically. While a page is a draft, private, password protected or in the trash, AriLinks stops linking to it, and starts again when it is published.

= What does the link report count? =
Links written in your post content and the automatic links AriLinks adds. Menus, sidebars, footers and links created by blocks that generate content on the fly (such as "Latest posts") are not counted. Pages are rescanned automatically when you update them.

= What is the CSV format? =
Columns: keyword, variants, url, nofollow, new_tab, case_sensitive, max_per_post, status. Separate variants with a | character. Only keyword and url are required. Files exported from AriLinks also contain target_post, post_types and source; a target_post ID is only kept on import when it points to the same address on the new site.

= Does it slow my site down? =
Rules and their target addresses are cached, and linking is a single pass over the text of the article being viewed. Nothing runs on archive pages, feeds or in the admin.

= Who can set keywords in the editor? =
Editors and administrators, because a keyword creates links across the whole site. Developers can change this with the `arilinks_editor_keywords_cap`, `arilinks_link_redirects`, `arilinks_idea_max_reach`, `arilinks_stock_phrases` filter.

= What happens to my data if I delete the plugin? =
Nothing, unless you tick the option in Settings to delete all links, statistics and the link report on uninstall.

== Screenshots ==

1. Link report: every page with its links in and out. Orphan pages are flagged with a one-click "Add keyword".
2. Links: all keyword rules with their target page, options, clicks and status.
3. Add link: pick the target page from your site, so the link follows it if its address changes.
4. Generate: create links in bulk from SEO focus keywords or post titles, with a review step.
5. Clicks: total clicks, clicks per day and your best performing links. No cookies or personal data.
6. Links column in the post list, showing links in and out at a glance.
7. Automatic links in a post (highlighted here using the arilink CSS class).

== Changelog ==

= 1.6.3 =
* Security: every database query now goes through $wpdb->prepare(), with placeholders for table and column names as well as values. No query is built from joined strings any more.
* Security: the [arilinks_skip] shortcode escapes its output.
* Changed: AriLinks now needs WordPress 6.2 or later.

= 1.6.2 =
* Fixed: in Bengali and other Indic scripts a link could stop in the middle of a word, before a vowel sign or hasanta (গাছ|ের), and the sign showed as a dotted circle. A keyword could also match the start of a different word (সন in সন্ধ্যা). Vowel signs, hasanta, nukta and joiners now count as part of the word, so a link never splits one.
* New: a Bengali keyword also links with its case ending, which goes inside the link: গাছের, আগুনে, বিজ্ঞানের, সাময়িকীর, বইগুলো, গাছটির.

= 1.6.1 =
* Fixed: a page deleted for good from the trash stayed in the Broken links report as "in the trash" until the next full rescan. It now leaves the report straight away.
* Changed: the link form cleans every submitted value as it is read.

= 1.6.0 =
* New: when a keyword links nowhere, AriLinks suggests other wordings of it that your pages really use: singular or plural, with or without a hyphen ("e-commerce", "ecommerce"), "&" or "and", "WordPress SEO" for "SEO for WordPress", shorter parts, and acronyms the target's title spells out ("Conversion Rate Optimization (CRO)"). Each shows how many pages use it; one click adds it as a variant. You see them in Links → "Links nowhere", on the link's own page, and while you type in Add link.

= 1.5.4 =
* Fixed: after Activate all (or any change that updates the link report), the message could say "0 links are now active" once the report finished updating. It now keeps the real numbers.
* Fixed: the Activate all question counted very common keywords that it leaves paused. It now says how many links it will turn on and how many very common keywords stay paused, and the button and the Overview step disappear when only very common keywords are paused.

= 1.5.3 =
* Improved: keyword ideas keep short words that carry meaning (SEO, Ads, AI, CRM), no longer run across commas, and never start or end with a year, a bare number or "&".

= 1.5.2 =
* Improved: better keyword ideas for orphan pages. Ideas no longer start or end with small words ("into", "with", "your"…) in English, Norwegian, Swedish, Danish, Finnish and German, never run across a colon or dash in the title, and skip stock phrases ("Complete Guide", "Best Practices", "Step by Step", "Case Study"…) and the site's own name.
* Improved: phrases found on more than 10% of your pages (at least 10) are no longer suggested, because a link from them says little about the page. Developers can change this with `arilinks_idea_max_reach`, and the stock phrase list with `arilinks_stock_phrases`.

= 1.5.1 =
* Fixed: a link to a page in the trash or unpublished is no longer listed as broken when its old address redirects (for example with AriSEO redirects, or any redirect plugin or server rule) or still opens. AriSEO redirects are read directly; otherwise AriLinks checks that one address once during the scan.
* Fixed: a long background scan could reuse an old result for a link after the page it points to changed.
* New: developer filter `arilinks_link_redirects`, `arilinks_idea_max_reach`, `arilinks_stock_phrases` to tell AriLinks whether an address redirects.

= 1.5.0 =
* New: broken internal links. Links written in your content that point to one of your pages in the trash, a draft, private or scheduled are listed on the Overview and in the link report ("Broken links"). The pages that link to a page are checked again as soon as it is trashed, unpublished or deleted. Addresses AriLinks cannot match to a page (archives, files, other sites) are never reported.
* New: anchor variety. When a page mentions several variants of a keyword, different pages link different variants instead of always the first one. On by default; Settings → Smart rules.
* New: Add link warns when the keyword is the exact title of a different page than the one it links to.

= 1.4.0 =
* New: AriLinks panel in the block editor sidebar, with a live check of how many pages mention your keywords. Saves straight away.
* New: keyword ideas for orphan pages in the link report, each with the number of pages that use it and a one-click "create".
* New: conflict checks. Links hidden by an older link with the same keyword are marked, listed on the Overview and filterable; Add link warns while you type.
* New: the same keyword can be used once per language on AriLanguages, Polylang and WPML sites.
* Changed: "Only on these pages" and "Pages to ignore" are chosen by searching page titles instead of typing IDs.
* Changed: six tabs instead of eight: Add link sits under Links, Import / Export and Clicks under Tools.

= 1.3.0 =
* New: Overview screen with your link health and a list of next steps built from your data, each with a one-click action.
* New: see how many pages mention a keyword before you save it. Add link checks while you type; Generate shows "Found on" for every suggestion and leaves keywords found nowhere else unticked.
* New: active keywords that link nowhere are marked "Links nowhere" in the Links list, with a filter to fix them.
* New: the link report updates itself in the background when links or settings change.
* New: AriSEO focus keywords in Generate, and AriLanguages support for same-language linking.
* Changed: "Activate all" leaves very common keywords such as "SEO" or "Blog" paused.
* Improved: screens work on phones and tablets.
* Fixed: uninstall with "delete data" now also removes the "already moved from another plugin" flags.

= 1.2.3 =
* Hardened: click tracking now ignores requests for links that do not exist or are paused, before storing anything.

= 1.2.2 =
* Changed: the "Switch to AriLinks" notice no longer appears on the Dashboard, only on the Plugins screen and AriLinks pages, and it can be dismissed.

= 1.2.1 =
* Fixed: if another plugin's links cannot be read from the database, "Switch from another plugin" now says so and moves nothing, instead of reporting 0 links.

= 1.2.0 =
* New: see where each link appears. The Links list has an "Appears on" column, and each link's page lists every page that shows it, plus pages that mention the keyword without a link and why.
* New: "AriLinks" in the admin bar on your own pages shows how many automatic links a page has and can highlight them. Only you see the highlight.
* New: switch from Internal Links Manager, Internal Link Juicer, Link Manager (DAEXT) or Automatic Internal Links for SEO. AriLinks finds their links, even when the plugin is inactive, and moves them in one click.
* New: on Polylang and WPML sites, links only connect pages in the same language.
* New: a clear notice when links are paused, with "Review" and "Activate all".
* New: very common keywords such as "SEO", "Blog" or "About" are flagged, and Generate leaves them unticked.

= 1.1.4 =
* New plugin icon and refreshed logo in the admin header.

= 1.1.3 =
* Plugin name shortened to AriLinks.

= 1.1.2 =
* Passes the WordPress.org Plugin Check with no errors or warnings.
* Fixed: the link report scan no longer bypasses other plugins' query filters (such as multilingual plugins).

= 1.1.1 =
* Fixed: CSV export now stops with a clear message if it cannot start, instead of sending a broken file.

= 1.1.0 =
* New: choose the target page from your site. Links follow address changes and pause while the page is unpublished or in the trash.
* New: Generate tab creates links from post titles and from Yoast SEO, Rank Math, SEOPress and All in One SEO focus keywords, with a review step.
* New: Link report with orphan pages, links in and out per page, and a one-click "Add keyword" for pages that need links.
* New: Links column in the post list.
* New: AriLinks box in the editor to set the keywords that link to a page.
* New: limit a link to chosen content types.
* New: skip elements by CSS class (default `no-arilinks`), and skip bold or italic text.
* New: sort and filter the links list by keyword, clicks and source.
* Fixed: plugin files are now in the folders the plugin loads them from.
* Fixed: automatic links now work in block themes.
* Fixed: keywords with &, apostrophes, curly quotes or non-breaking spaces now match.
* Fixed: a keyword such as "amp" could be linked inside an HTML entity like &amp; and break it.
* Fixed: text after an inline script containing "<" was not linked.
* Fixed: an attribute value containing ">" could let a keyword be linked inside a tag.
* Fixed: large CSV imports cleared the cache once per row; now once per import.
* Fixed: keywords longer than the database column failed to save silently.
* Fixed: uninstall now cleans up every site on multisite.
* Improved: click tracking ignores known bots and right clicks, and hashes the short-lived rate-limit key with the site salt.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.6.3 =
Safer database queries and an escaped shortcode. Needs WordPress 6.2 or later.

= 1.6.0 =
Keywords that link nowhere now get one-click suggestions of wordings your pages really use.

= 1.5.4 =
Activate all shows the right counts.

= 1.5.3 =
Sharper keyword ideas: "Facebook Ads" and "SEO Strategies" are offered, phrases across commas and years at the edge are not.

= 1.5.2 =
Better keyword ideas for orphan pages: no small-word edges, stock phrases or very common phrases.

= 1.5.1 =
Links whose old address redirects are no longer listed as broken.

= 1.5.0 =
Broken internal links on the Overview, varied anchor text and a warning when a keyword is another page's title.

= 1.4.0 =
Editor sidebar panel, one-click keyword ideas for orphan pages, conflict checks and page pickers.

= 1.3.0 =
New Overview screen, keyword reach checks before you save, a self-updating link report, and AriSEO and AriLanguages support.

= 1.2.3 =
Small hardening of click tracking.

= 1.2.2 =
Quieter notice for switching from another link plugin.

= 1.2.1 =
Clearer message when moving links from another plugin fails.

= 1.2.0 =
See where each link appears, highlight links on your pages, switch from other link plugins, and same-language linking for Polylang and WPML.

= 1.1.4 =
Visual refresh only.

= 1.1.3 =
Name change only.

= 1.1.2 =
Code-quality release that passes WordPress.org Plugin Check.

= 1.1.1 =
Small fix for CSV export.

= 1.1.0 =
Pick target pages from your site, generate links from titles and focus keywords, and find orphan pages. Existing links are kept.
