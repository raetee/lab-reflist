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

Lab Reflist shows publication lists for research groups. Each list comes from a saved literature search (a Boolean query) in Europe PMC or PubMed, refined with lists of papers to always include or exclude. Results are fetched in the background and cached, so visitors never wait for an external service.

This is an early development version (0.1.0). Lists are managed under Reference Lists in the admin menu and shown on a page with the shortcode [lab_reflist list="your-list-slug"]. A list can have several named views (for example a short one for the home page), each with its own shortcode: [lab_reflist list="your-list-slug" view="home-page"]. Administrators can also define shared views in Settings that every list can use, such as a short sidebar list for each scientist. The block editor block comes in a later version.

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

== Changelog ==

= 0.1.0 =
* Development version: reference lists with Europe PMC and PubMed sources, background refresh, [lab_reflist] shortcode, named views.
