=== Lab Reflist ===
Contributors: raetee
Tags: publications, references, pubmed, bibliography, research
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show lists of scientific references on your site, each generated from a saved Europe PMC or PubMed search.

== Description ==

Lab Reflist shows publication lists for research groups. Each list comes from a saved literature search (a Boolean query) in Europe PMC or PubMed, refined with lists of papers to always include or exclude. Results are fetched in the background and cached, so visitors never wait for an external service.

This is an early development version (0.1.0). It contains the data layer and a developer debug page (Tools → Lab Reflist debug) only.

== External services ==

This plugin connects to the literature database chosen for each list. It sends nothing until an administrator or list editor runs a search.

**Europe PMC REST API** (EMBL-EBI), https://europepmc.org/
* What is sent: the search query of the list, the site address and the contact email from the plugin settings (in the User-Agent header).
* When: when a list is saved, previewed or refreshed (manually or on its schedule), and when the debug page runs a search.
* Terms of use: https://www.ebi.ac.uk/about/terms-of-use
* Privacy notice: https://www.ebi.ac.uk/data-protection/privacy-notice/embl-ebi-public-website/

**NCBI E-utilities (PubMed)**, U.S. National Library of Medicine, https://www.ncbi.nlm.nih.gov/
* What is sent: the search query of the list, the tool name "lab-reflist", the contact email and, if configured, an NCBI API key.
* When: as above, for lists that use PubMed.
* Disclaimer and usage policies: https://pubmed.ncbi.nlm.nih.gov/disclaimer/ and https://www.nlm.nih.gov/web_policies.html
* Privacy policy: https://www.nlm.nih.gov/privacy.html

== Changelog ==

= 0.1.0 =
* Development version: data sources (Europe PMC, PubMed), normalised records, debug page.
