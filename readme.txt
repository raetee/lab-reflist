=== Lab Reflist ===
Contributors: raetee
Tags: publications, references, pubmed, bibliography, research
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show lists of scientific references on your site, each generated from a saved Europe PMC or PubMed search.

== Description ==

Lab Reflist shows publication lists for research groups: a lab's papers, one scientist's papers, or papers on a topic. Each list comes from a saved literature search (a Boolean query) in Europe PMC or PubMed. Results are fetched in the background and stored, so visitors never wait for, or depend on, an external service.

**Lists**

* Choose Europe PMC (includes preprints) or PubMed for each list, and enter a query in that database's own syntax.
* "Build an author query" drafts a query from a name, name variants, ORCID iD and affiliation keywords. The Help page explains author searches with examples for both databases.
* "Test query" previews the results before you save, with a one-click "Exclude" for papers by a namesake.
* "Always exclude" and "Always include" boxes take PMIDs, PMCIDs, DOIs and preprint ids.
* Optional year range, preprint handling (hide preprints that have since been published), publication types to leave out, sort order and maximum number of results.

**Display**

* Citations in NLM/Vancouver style, with DOI, Europe PMC and PubMed links.
* Your group's names in bold, year headings, numbered or bulleted lists, and a "Show all" button for long lists. No JavaScript on your pages.
* **Views**: one list can look different on different pages, for example the full list on a publications page and the five most recent papers on the home page. Each view has its own shortcode.
* **Shared views**: define a view once (for example a short "Sidebar" view) and use it with every list, such as on each scientist's profile page.
* A "Reference list" block for the block editor, and the `[lab_reflist list="team"]` shortcode for the classic editor and page builders.
* Themes can override the template and the small stylesheet.

**Reliable and light**

* A page view never contacts Europe PMC or PubMed. Lists are shown from stored results and cached HTML.
* A failed refresh never replaces good results: the last good list stays on the page and the plugin tries again later.
* Lists refresh in the background on a schedule you choose, straight after saving, or when you click "Refresh now".

= Background refreshes and WP-Cron =

Lists are refreshed in the background by WP-Cron, which WordPress runs when someone visits the site. On a site with few visitors a refresh can be late. If your host lets you, add a server cron job that requests https://your-site/wp-cron.php every 15 minutes or so. A list is also refreshed straight after it is saved, and the "Refresh now" link on the Reference Lists screen refreshes one immediately. If a refresh fails, the previous results stay on the page and the plugin tries again later, waiting longer after each failure (from 15 minutes up to 7 days).

== External services ==

This plugin connects to the literature database chosen for each list. It sends nothing until an administrator or list editor runs a search.

**Europe PMC REST API** (EMBL-EBI), https://europepmc.org/
* What is sent: the search query of the list, the site address and the contact email from the plugin settings (in the User-Agent header).
* When: when a list is saved, previewed or refreshed (manually, after saving, or on its schedule). Page views never contact these services: they show the stored results.
* Terms of use: https://www.ebi.ac.uk/about/terms-of-use
* Privacy notice: https://www.ebi.ac.uk/data-protection/privacy-notice/embl-ebi-public-website/

**NCBI E-utilities (PubMed)**, U.S. National Library of Medicine, https://www.ncbi.nlm.nih.gov/
* What is sent: the search query of the list, the tool name "lab-reflist", the contact email and, if configured, an NCBI API key.
* When: as above, for lists that use PubMed.
* Disclaimer and usage policies: https://pubmed.ncbi.nlm.nih.gov/disclaimer/ and https://www.nlm.nih.gov/web_policies.html
* Privacy policy: https://www.nlm.nih.gov/privacy.html

== Installation ==

1. Install and activate the plugin from Plugins → Add New, or upload the `lab-reflist` folder to `/wp-content/plugins/`.
2. Go to Reference Lists → Settings. Check the contact email (sent to the databases so they can reach you about a problem). If you use PubMed a lot, add a free NCBI API key.
3. Go to Reference Lists → Add New. Give the list a name, choose the database and enter a query, or use "Build an author query". Click "Test query" to check the results, exclude any wrong papers, and publish.
4. Copy the shortcode from the list, or add a "Reference list" block to a page and choose the list.

== Frequently Asked Questions ==

= How do I write a good query for one scientist? =

Start with "Build an author query" on the list's edit screen, then click "Test query". Reference Lists → Help explains name searches, ORCID iDs, affiliations and topic keywords, with examples for both databases. Use "Always exclude" for the few papers by a namesake that a query cannot separate.

= A paper I expected is missing. Why? =

Check, in this order: the list's "Always exclude" box; the excluded publication types and preprint settings; the year range; and the Refresh box, which says when the database found more papers than "Maximum results" keeps. The sort order decides which papers are kept when there are more: "Publication date, newest first" keeps the most recent. A very new paper may also not be in the database yet.

= Can a list look different on different pages? =

Yes. Add views on the list's edit screen (Display → Other views), each with its own shortcode, for example `[lab_reflist list="team" view="home-page"]`. For a view you want on many lists, such as a short sidebar list on every profile page, add a shared view in Reference Lists → Settings.

= Will it slow down my site? =

No. Page views read the stored results and a cached copy of the HTML; they never contact Europe PMC or PubMed. The stylesheet is a few hundred bytes and is only loaded on pages that show a list. There is no JavaScript on your pages.

= What happens if Europe PMC or PubMed is unavailable? =

Your pages keep showing the last good results. The list's edit screen and the Settings page show the error, and the plugin tries again later.

= Does it work with page builders? =

Yes. Paste the shortcode into a text or HTML module (for example in Beaver Builder). In the block editor, use the "Reference list" block.

= Can my theme change how lists look? =

Yes. Copy `templates/list.php` from the plugin to `your-theme/lab-reflist/list.php` and edit it there. You can switch off the plugin's stylesheet in Settings and style the `labrl-` classes yourself. Developers can also use the `labrl_record` and `labrl_reference_html` filters.

= Who can manage lists? =

Administrators and Editors. Only Administrators can change the Settings page, including shared views.

= What happens to my lists if I delete the plugin? =

They are kept, so you can reinstall without losing anything. To remove all lists and settings when the plugin is deleted, tick "Delete all lists and settings when the plugin is deleted" in Settings first.

== Screenshots ==

1. A publication list on a page, with year headings and the group's names in bold.
2. The list edit screen: database, query, "Build an author query" and "Test query".
3. Display settings: the default view, other views and shared views, each with its shortcode.
4. The "Reference list" block, with the list and view pickers in the sidebar.
5. Settings: connection, display defaults, shared views and diagnostics.

== Changelog ==

= 0.1.0 =
* First version: reference lists from Europe PMC and PubMed searches, query helper and preview, manual include/exclude, background refresh, views and shared views, shortcode and block.

== Upgrade Notice ==

= 0.1.0 =
First version.
