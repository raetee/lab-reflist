# Testing Lab Reflist on the staging site

A step-by-step checklist for installing the plugin on the staging site and checking it against the acceptance criteria (SPEC.md section 10). Work through it in order and note anything unexpected in the "Result" column, or tell Claude Code.

**Never install it on the live site yet.** This is for the staging copy only.

## Before you start

- [ ] The staging site runs **WordPress 6.8 or newer** and **PHP 8.1 or newer** (Tools → Site Health → Info → Server shows the PHP version).
- [ ] You can log in to staging as an Administrator.
- [ ] You have the release ZIP `lab-reflist-0.1.0.zip` (from the GitHub release page, Assets section). Don't unzip it.

## 1. Install and set up

- [ ] Plugins → Add New → Upload Plugin → choose the ZIP → Install Now → Activate.
- [ ] A **Reference Lists** menu appears in the admin sidebar.
- [ ] Reference Lists → Settings: check the **Contact email** (the databases may write to it about a problem). Leave the NCBI API key empty for now. Save.

## 2. Recreate the comparison list

This recreates the "Recent publications" list on the live page https://lochmullerlab.org/person/hanns-lochmuller/ (old shortcode `[pmid-refs key=hanns limit=11 wrap=p linktext='See more on PubMed ']`).

Reference Lists → Add New, then:

| Field | Value |
|---|---|
| List name | Hanns Lochmüller |
| Slug | `hanns` |
| Source | PubMed |
| Query | `lochmuller h` |
| Leave out these publication types | untick "Errata and corrections" for an exact match (see the note below) |
| Maximum results | 11 |
| Sort | Date added to the database, newest first |
| Display → Layout | Paragraphs |
| Display → Options | tick "View full search" link under the list |
| Highlight author names | `Lochmüller H` |
| "View full search" link text | See more on PubMed |

- [ ] Click **Test query**: 25 results appear, starting with the same papers as the live page.
- [ ] Click **Publish**. The Refresh box says "Done: 11 references stored."

Expected result: on 2026-12-08 the plugin, set up like this in Playground, gave **exactly the same 11 PMIDs in the same order** as the live page (43133586 … 42509760). Differences are in formatting only:

| | Old plugin (live) | Lab Reflist |
|---|---|---|
| Authors | `Ramdas, S, Atalaia, A, … et al..` all in bold | `Ramdas S, Atalaia A, …, et al.` (NLM style), only "Lochmüller H" in bold |
| Journal details | `Neurol Clin Pract. 2027.17 (1)e200690` | `Neurol Clin Pract. 2027;17(1):e200690.` |
| Links | `PMID:43131495` (PubMed only) | DOI · Europe PMC · PubMed |
| Errata | shows the "Correction: …" notice | leaves it out by default (tick "Errata and corrections" to hide it, the default) |

## 3. Put it on a staging page

- [ ] Open the staging copy of the Hanns Lochmüller profile page in Beaver Builder. Add a **Text Editor** (or HTML) module under "Recent publications" with `[lab_reflist list="hanns"]`. Save and publish the staging page.
- [ ] The list appears and looks right in the theme. Compare it side by side with the live page.
- [ ] In a private/incognito window (logged out), the list still appears.
- [ ] Try a wrong slug, `[lab_reflist list="hans"]`: logged in, you see a message explaining it; logged out, nothing is shown.

## 4. Acceptance criteria

| # | What to do | Expected | Result |
|---|---|---|---|
| 1 | Create a new list for one team member: use **Build an author query**, **Test query**, click **Exclude** on two wrong papers, publish, and paste the shortcode into a Beaver Builder module. | The two papers are in "Always exclude" and not on the page. Citations look correct. | |
| 2 | On the `hanns` list, add a view "Home page" with "Show at most" 3 and layout "Bulleted list". Use `[lab_reflist list="hanns" view="home-page"]` on a staging page. Also try `view="nonexistent"`. | 3 bulleted items. The unknown view shows the default view, plus a notice for you only. | |
| 3 | Simulate a database problem: in Settings, enter `notarealkey` as the NCBI API key and save. On the `hanns` list click **Refresh now**. | The page still shows the 11 papers. The Refresh box says "The data source returned HTTP status 400: API key invalid". **Afterwards tick "Remove the saved key" and save.** | |
| 4 | Make a list with "Maximum results" 200 and view its page logged out. Reload it a few times. | It loads quickly. (Claude can check the HTML is cached, if you want.) | |
| 5 | Make a second list with the same search in Europe PMC (`AUTH:"Lochmuller H"`) and compare it with the PubMed one. | Citations look the same; Europe PMC may fill in more page numbers and may include preprints. | |
| 6 | Look at any list. | Every reference with a DOI has a DOI link, and every one has a Europe PMC link; a PubMed link when it has a PMID. | |
| 7 | (Done by Claude) | CI is green on GitHub. | |
| 8 | Deactivate the plugin, then activate it again. | Lists, settings and pages are unchanged. | |
| 8b | Only at the very end, if you want to test removal: Settings → tick "Delete all lists and settings when the plugin is deleted", save, then deactivate and **Delete** the plugin. | Reference Lists is gone; reinstalling starts empty. Pages show the raw shortcode text until you remove it. | |

## 5. Background refreshes (WP-Cron)

This can't be tested in Playground, so staging is the first real test.

- [ ] Note **Next automatic refresh** in a list's Refresh box. Some time after that moment, while people (or you) visit the site, **Last successful refresh** should move forward.
- [ ] Reference Lists → Settings → Diagnostics shows a recent "Last background check".
- [ ] If nothing happens on a quiet staging site, that's WP-Cron waiting for visitors (see readme.txt). Tell Claude Code what the Diagnostics section says.

## 6. Accessibility spot checks

- [ ] Tab through the staging page with the keyboard: "Show all" (if used) and every link get a visible outline, and Enter opens "Show all".
- [ ] Year headings (if used) fit the page: under a Heading 3 such as "Recent publications", choose **Heading 4** for the year headings.

## What to send back

For anything that looks wrong: the page address (staging), a screenshot, and the text of any message in the Refresh box or Diagnostics. No passwords or API keys.
