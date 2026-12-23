=== TirtaSadewa AI Content Assistant – AI SEO Article Generator ===
Contributors: tirtasadewa
Tags: ai writer, ai content generator, seo, article generator, meta description
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI writer and SEO article generator: write full SEO articles, meta descriptions, FAQ schema, internal links, bulk SEO audit — with your own AI key or locally.

== Description ==

TirtaSadewa AI Content Assistant is a complete content and SEO toolkit for WordPress. Every feature is fully available to every user. It works locally with no API key, with the WordPress core AI Client (WordPress 7.0+, provider configured under Settings > Connectors), or with your own OpenAI-compatible AI provider. See the External services section for exactly what is sent, when, and to whom.

**Editor panel — eleven one-click helpers**

* Scored title ideas, each at most 50 characters
* SEO meta description targeting 150 characters, with live counter, saved and output in the page head
* SEO slug / URL from your focus keyword
* Image alt text, caption and suggested file name (keyword once, naturally)
* Smart SEO analysis: score, 12 checks, fix list, natural keyword placement
* Long-tail keyword ideas with labelled heuristic opportunity scores (not search-volume data)
* Automatic table of contents from H2/H3 headings
* Excerpt
* FAQ schema: question-style H2/H3 headings with their answers become JSON-LD FAQPage, enabled per post
* Internal link suggestions from related posts, insert in one click or copy the HTML
* Readability score with a list of long sentences to split

Per-post switches control FAQ schema, Article schema, and social meta. If a major SEO plugin is active, meta description, social meta, and Article schema are left to that plugin so nothing is duplicated.

**Automatic head output**

Open Graph and Twitter Card meta plus JSON-LD Article/BlogPosting schema for published posts, each with a global switch in settings and per-post overrides.

**Full SEO article generator**

AI Content > Buat Artikel SEO: enter a keyword/topic, pick a length (about 1,200 / 1,500 / 1,800 / 2,500 words), language, and tone. Your configured AI writes the complete article in stages (H2/H3 outline, introduction, each section, 5-question FAQ, closing) with visible progress and per-stage retry. The result includes SEO title, meta description, slug, excerpt, featured-image alt/caption/file name, internal links to real posts on your site, table of contents, FAQ schema, social meta, and the 12-check SEO score. Save as draft or schedule through the SEO gate. This feature requires a configured AI provider; without one it refuses honestly instead of fabricating a static article.

**SEO-gated scheduling**

Pick a publish time in the editor panel and click "Cek SEO & jadwalkan": the post is scheduled only if it passes the SEO gate (title 15–60 characters, meta 110–160, SEO slug, at least one internal link, featured image with alt text, at least 300 words). If it fails, you get the fix list and nothing is scheduled. An hourly local re-check returns scheduled posts that drop below standard to draft with a warning. The scheduled queue is visible on the Audit screen.

**Bulk SEO audit**

AI Content > Audit SEO lists all posts and pages with SEO score, missing meta/excerpt/alt, word count, and issue list, with status/issue/title filters and direct Edit links. Summary cards count published posts missing meta, excerpt, or image alt.

**SEO intelligence (AI Content > Kecerdasan SEO)**

* **Topic authority clusters** — published articles mapped into pillars and clusters from categories/tags/focus keywords, keyword cannibalisation detected, topic gaps shown, next articles suggested with internal links and a one-click "create article" button.
* **Self-healing content** — weekly local scan plus manual scan for missing meta/alt, broken internal links, thin/stale content, and low scores. AI fixes are shown as old-vs-new previews and applied only after you approve each field.
* **AI fact guard** — numeric, percentage, date, and superlative claims are flagged and assessed against sources you provide; high-risk unsourced claims hold scheduling at the SEO gate. The plugin honestly does not verify facts against the internet.
* **Spreadsheet to SEO pages** — upload a CSV/XLSX of products/services/cities (max 2 MB, 100 rows), map columns, preview a unique AI introduction per row, then create anti-duplicate SEO drafts, max 20 per batch.
* **Author style DNA** — a style profile learned from 2–5 of your existing articles (sentence/paragraph rhythm, forms of address, structure) used by the article generator; can be disabled or deleted at any time.

**Optional full-page templates (opt-in, off by default)**

Five complete one-look styles — News Portal, Encyclopedia, Personal Blog, Magazine, Documentation — plus a Classic style. When you enable them in settings, the home page, categories, archives, search, and single posts follow the chosen style instead of your theme, with matching schema (NewsArticle/Article/BlogPosting/TechArticle), BreadcrumbList, FAQPage, social meta, canonical, table of contents, and related posts. Accent and header/footer colours are configurable. Templates are **off by default** and are never switched on by activation or upgrade; turning them off returns your theme unchanged.

**AI agent foundation (AI Content > Pondasi Agent)**

Your own AI agent can connect through scoped tokens (read/write/approve) at the `taca/v1/agent` REST namespace: capability manifest, read status/articles, create article drafts (always drafts), an idempotent task queue with retry/lease, and publish requests that require human approval and must still pass the SEO gate. Includes HMAC-signed webhooks to a URL you configure, an audit log, rate limiting, and instant token revocation. Your AI endpoint, model, and API key are never exposed to the agent, and no credentials of the plugin author or any AI service are embedded. Nothing is connected until you create a token yourself.

**Local mode and honest fallback**

Without any AI provider, the local helpers, FAQ schema, internal links, readability, social meta, Article schema, and bulk audit work immediately. When AI is not configured or a provider call fails, clearly labelled local suggestions are used instead — never presented as AI output.

Built by [Rahman Tirta Anugrah](https://tirtasadewa.cv), a custom WordPress developer.

== External services ==

This plugin can optionally connect to external services. None of them is required for the local features, nothing is tracked, and no data is ever sent to the plugin author.

**1. AI provider (optional).** AI generation is used only when a provider is configured and a user clicks a button for an AI feature (editor helpers, article generator, self-healing fix proposals, fact guard, spreadsheet introductions, style DNA analysis, or the settings connection test). Nothing is sent on page load, on save, on publish, or in the background; the scheduled local scans (hourly schedule re-check, weekly self-healing scan) run entirely on your site and send nothing externally.

What is sent depends on the feature you clicked: the focus keyword, post title, and post content (for editor helpers, up to the first 4,000 characters as plain text); the keyword/topic, language, tone, and generated outline/sections for the article generator; the flagged claims and the sources you pasted for the fact guard; the spreadsheet rows you uploaded for spreadsheet-to-SEO drafts; and the sample articles you selected for style DNA. No user accounts, email addresses, or site settings are sent.

Which service receives it is chosen and configured by the site owner, using the first available route:

* **WordPress core AI Client (WordPress 7.0+).** The request is routed by WordPress to the AI provider the site owner configured under Settings > Connectors. The plugin does not see or store that provider's credentials. Which company receives the prompt depends on the provider the site owner installed and configured, and that provider's own terms of service and privacy policy apply. Site owners should review the terms and privacy policy of the provider they configure in Connectors.
* **Your own OpenAI-compatible provider (fallback).** If no core AI provider is available and the site owner has saved their own API key in AI Content > Pengaturan, the prompt is sent directly to the base URL saved there (HTTPS required; the pre-filled default is OpenAI's API, https://api.openai.com/v1, with model gpt-4o-mini — no key is pre-filled). For OpenAI, see the [OpenAI Services Agreement](https://openai.com/policies/services-agreement/) and [OpenAI Privacy Policy](https://openai.com/policies/row-privacy-policy/). If the site owner changes the base URL to a different OpenAI-compatible provider, that provider's terms of service and privacy policy apply instead, and the site owner is responsible for reviewing them before saving a key. The key is stored encrypted on your site, sent only to the endpoint you entered, never shown again, and never written to logs.

If the external service returns an error, the plugin falls back to a labelled local suggestion where one exists, or reports the error honestly (for example, the article generator refuses rather than fabricating content).

**2. Agent webhook (optional, your own URL).** If the site owner enters a webhook URL in AI Content > Pondasi Agent, the plugin sends signed event notifications (HMAC-SHA256) to that exact URL when agent tasks/approvals change state. The payload contains the event name and related task/approval identifiers and status — not your AI credentials. The destination is entirely chosen by the site owner; the receiving service's own terms and privacy policy apply. No webhook is sent until a URL is configured.

**3. Inbound agent API (no outbound data).** The `taca/v1/agent` REST endpoints only respond to requests presenting a token the site owner created in the plugin. Tokens are stored hashed, are scoped (read/write/approve), rate-limited, and can be revoked instantly. Publish actions requested by an agent require human approval in the admin and must pass the SEO gate.

== Installation ==

1. Install from the WordPress.org plugin directory, or upload the plugin folder to `/wp-content/plugins/`, then activate it.
2. Open any post: the TirtaSadewa AI Content Assistant panel is in the editor. Enter a focus keyword and click a helper.
3. Optional AI: on WordPress 7.0+, configure a provider under Settings > Connectors, or go to AI Content > Pengaturan and save your own OpenAI-compatible endpoint, model, and API key, then click Tes koneksi AI.
4. AI Content > Audit SEO audits all posts at once; AI Content > Buat Artikel SEO generates full articles; AI Content > Kecerdasan SEO holds clusters, self-healing, fact guard, spreadsheet drafts, and style DNA.
5. Templates and the agent foundation are opt-in: enable templates in AI Content > Pengaturan, and create agent tokens in AI Content > Pondasi Agent only if you use your own agent.

== Frequently Asked Questions ==

= Do I need an API key? =

No. Local mode works immediately, including FAQ schema, internal links, readability, social meta, Article schema, and the bulk audit. AI generation is optional: on WordPress 7.0+ it can use the provider configured in Settings > Connectors, or you can save your own API key in the plugin settings. The full article generator and AI fix proposals do require a configured AI provider and say so honestly when none is set.

= What data is sent to an AI provider? =

Only the content needed for the feature you clicked — keyword, title, and content for editor helpers; topic and outline for article generation; claims and your pasted sources for the fact guard; uploaded spreadsheet rows; selected sample articles for style DNA — and only when you click that feature while a provider is configured. No analytics, no tracking, no data to the author. See the External services section for full details.

= Which providers are supported? =

On WordPress 7.0+, any provider configured through the WordPress AI Client (Settings > Connectors). As a fallback, any OpenAI-compatible chat completions endpoint: set the base URL and model in AI Content > Pengaturan.

= Will the templates change my site's appearance automatically? =

No. Templates are off by default, including after upgrading from earlier versions. They only replace your theme's front end if you explicitly enable them in settings, and disabling them restores your theme unchanged.

= I already use another SEO plugin. Will output be duplicated? =

Meta description, social meta, and Article schema from this plugin are automatically withheld when a major SEO plugin is detected, so nothing is duplicated. The editor helpers, per-post FAQ schema, internal links, readability, and bulk audit keep working.

= Are the scores real search data? =

No, and the interface says so: title, long-tail, analysis, internal-link, and readability scores are transparent heuristics computed on your site, not search-volume data.

= What happens when the plugin is deleted? =

Plugin options, agent tokens/tables, and plugin post meta (meta description, focus keyword, schema switches, and similar) are removed, and scheduled local checks are cleared. Your article content is not touched, including tables of contents and internal links you inserted.

= Can this AI writer generate a full SEO article? =

Yes. The article generator writes a complete SEO article of 1,200–2,500 words in stages, with headings, meta description, FAQ schema, and internal link suggestions. You review and edit everything before publishing; nothing is published automatically.

= Is this an AI content generator that works without an API key? =

Yes. Every helper also works locally with no API key. For AI generation you can use the WordPress core AI Client (WordPress 7.0+) or your own OpenAI-compatible API key. There is no subscription and no locked features.

== Screenshots ==

1. Editor panel with the one-click helpers and per-post schema switches.
2. Settings page — local mode by default, optional AI provider, template and head-output switches.
3. Full SEO article builder — 1,200–2,500 words in stages, saved as a draft or scheduled behind the SEO gate.

== Changelog ==

= 2.0.0 =
* Complete feature set: eleven editor helpers (added FAQ schema, internal link suggestions, readability score), automatic social meta and Article schema with per-post switches.
* New: full SEO article generator (about 1,200–2,500 words, staged with progress and per-stage retry; requires a configured AI provider).
* New: SEO-gated scheduling with hourly local re-check and scheduled queue on the Audit screen.
* New: bulk SEO audit dashboard with filters and Edit links.
* New: SEO intelligence — topic authority clusters with cannibalisation detection, self-healing content with approved AI fix previews, AI fact guard, spreadsheet (CSV/XLSX) to SEO drafts, author style DNA.
* New: optional full-page templates in five styles plus Classic. Off by default and never enabled by activation or upgrade.
* New: AI agent foundation — scoped tokens, capability manifest, draft creation, idempotent task queue, human-approved publishing behind the SEO gate, HMAC webhooks to your own URL, audit log, rate limiting.
* AI routes: WordPress core AI Client first on WordPress 7.0+, own OpenAI-compatible endpoint/key as fallback, labelled local fallback when AI is unavailable. API key stored encrypted, HTTPS endpoints only.
* Readme: full External services disclosure for the AI provider routes and the optional agent webhook.

= 1.2.0 =
* Renamed to TirtaSadewa AI Content Assistant (slug and text domain: tirtasadewa-ai-content-assistant). Existing settings and post meta are kept.
* AI generation now uses the WordPress core AI Client first on WordPress 7.0+ (provider configured under Settings > Connectors); the own-key OpenAI-compatible route remains as a fallback, and local mode is unchanged.
* Readme: corrected the helper count to eight and added a full External services section.
* Settings page lists all eight helpers; meta description wording aligned to the 150-character target.

= 1.1.0 =
* Focus keyword field saved per post.
* Titles capped at 50 characters with heuristic scores; meta targets 150 characters.
* New: SEO slug, image caption/file-name suggestions, smart SEO analysis with fix list and keyword placement, long-tail keyword generator, automatic table of contents.
* Scores are transparent heuristics, not search-volume data.

= 1.0.0 =
* Initial release: title ideas, meta description, excerpt, and alt text, locally or with your own AI key.
