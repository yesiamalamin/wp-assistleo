=== WP AssistLEO ===
Contributors: wpassistleo
Tags: chatbot, ai, openai, career, resume
Requires at least: 6.5
Tested up to: 7.0
Requires PHP: 8.0
Stable tag: 1.13.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI career-assistant chat widget: site Q&A, job search, CV/resume analysis, and mock interview practice, in one continuous conversation.

== Description ==

WP AssistLEO adds an AI-powered chat widget to your WordPress site, backed by the OpenAI API. Instead of separate screens per feature, visitors have one continuous conversation and the assistant figures out what they need:

* **Site Q&A** - answers questions using your site's actual published content (posts, pages, and other configured post types), plus any FAQ/About/Contact page content and admin-entered "trained" answers.
* **Job search** - searches your site's job listings and shares only real matches with real links; it will not invent a job posting if none exist.
* **CV / resume analysis** - visitors upload a PDF or DOCX in the chat; the plugin extracts the text and returns an AI-generated score, summary, strengths, weaknesses, suggestions, and any matching job listings.
* **Mock interview practice** - conducts a one-question-at-a-time mock interview, grounded in the visitor's uploaded CV when available, and gives a final score with feedback.
* **Voice input/output** - optional microphone input (transcribed via OpenAI Whisper) and text-to-speech playback of replies, when the visitor's browser supports it.
* **In-chat form assistance** - automatically detects installed Contact Form 7, Gravity Forms, WPForms, or Ninja Forms and guides visitors through submitting a request conversationally, without exposing plugin/technical details.
* **"Talk to a human"** - lets a visitor request human follow-up; emails the site admin (or a configured address) with visitor details and the recent conversation.
* **Business hours** - optionally show an offline message and hide the human-handoff option outside configured hours.
* **Visitor recognition and chat history** - identifies visitors by name/email (or automatically for logged-in WordPress users) and, once known, can restore recent conversation history on return visits. History retention is configurable, with automatic cleanup of old records.
* **Feedback** - visitors can rate individual replies with a thumbs up/down.
* **New-post notifications** - optionally emails known visitors when a new post matches their stated profession.
* **Admin dashboard** - at-a-glance stats (API status, messages, visitors, feedback score, trained answers, unanswered topics), a 7-day activity chart, a conversations viewer, and an analytics view of topics visitors asked about that your site couldn't answer.
* **Training tab** - admins (and any additional roles you allow) can add custom Q&A pairs the assistant always prioritizes, or train it on the content of a specific page URL.
* **Appearance customization** - primary color, widget position, bubble colors, corner style, light/dark/auto theme, custom or demo bot/agent images, and custom welcome/header text per capability.
* **Rate limiting** - a configurable per-visitor request limit protects your OpenAI usage from abuse.
* **Custom SMTP** - a dedicated SMTP settings page (with a test-email tool) used for all outgoing plugin email.
* **Visitor list** - view and export (CSV) everyone who has shared their contact details with the assistant.
* **Error Logs** - a dedicated admin page for reviewing plugin-specific errors (API failures, database write failures, unhandled exceptions), with severity/keyword filtering, a Clear Logs action, and CSV download. Entries are rotated automatically after 30 days. Never records API keys or visitor-identifying content.
* **Home Screen** - opening the widget now shows a customizable landing page first: an uploadable banner image with editable title/description/colors, and a menu of "Chat with (your chatbot name)", Help Center, and Live Chat with Human. A bottom navigation bar (Home / Chat) switches between the landing page and the existing AI conversation.
* **Help Center** - a self-service knowledge base managed like any WordPress content (its own Categories and Articles screens): unlimited categories and articles, drag-free ordering fields, per-category and per-article enable/disable, and a searchable accordion view in the widget.
* **Live Chat with Human** - optionally add a menu item that opens a direct chat link (WhatsApp, Messenger, Tawk.to, or a custom URL) - separate from the existing in-conversation "Talk to a human" handoff.

An OpenAI API key is required. You provide your own key and choose the model (default: gpt-4o-mini) under the plugin's AI Settings tab; usage is billed by OpenAI to your account.

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/wp-assistleo` directory, or install the plugin zip directly through the WordPress "Plugins > Add New" screen.
2. Activate the plugin through the "Plugins" screen in WordPress.
3. Go to the new "WP AssistLEO" menu item in your WordPress admin.
4. Under the "AI Settings" tab, enter your OpenAI API key. The chat widget will not respond until a key is configured.
5. Optionally configure the Chat Widget, Appearance, Home Screen (banner, menu, Help Center, Live Chat), Integrations (contact info, business hours), Forms, and Training tabs to match your site.

== Frequently Asked Questions ==

= Do I need an OpenAI API key? =

Yes. WP AssistLEO uses your own OpenAI API key to generate responses, transcribe voice input, and synthesize voice output. Usage is billed to your OpenAI account.

= What file types are supported for CV/resume analysis? =

PDF and DOCX.

= Can visitors chat anonymously? =

Yes. Chat works for anonymous visitors within a single browser session. Chat history is only carried forward across sessions once a visitor is identified (by providing their name/email, or by being logged in to WordPress).

= Does this integrate with my existing contact form? =

The plugin automatically detects Contact Form 7, Gravity Forms, WPForms, and Ninja Forms installed on your site and can guide visitors through submitting a request via the chat widget.

= Can I add my own answers for the assistant to use? =

Yes, under the Training tab. Trained answers take priority over general site content. By default only Administrators can manage training data, but you can grant this to Editor, Author, or Contributor roles from the same tab.

= Can I control how long chat history is kept? =

Yes, under the AI Settings tab. A daily cleanup task removes conversation history older than the configured number of days.

= Does this plugin send outgoing email? =

Yes - for form submissions handled through the chat, "talk to a human" requests, and (optionally) new-post notifications to known visitors. A dedicated SMTP Settings page lets you configure a custom outgoing mail server for this.

== Screenshots ==

1. The chat widget on the front end of the site.
2. The AI Settings tab in the admin area.
3. The admin dashboard with usage stats.

(Screenshot images are not included in this package; add screenshot-1.png, screenshot-2.png, etc. to the plugin's directory before submitting to a plugin directory.)

== Changelog ==

= 1.13.0 =
* Added a backend Error Logs page (AI Settings menu) for reviewing plugin-specific errors, with filtering, searching, clearing, and CSV download. Old entries are rotated automatically.
* Added a customizable Home Screen landing page (banner + menu) shown when the widget opens, with a Home/Chat bottom navigation bar. The existing AI chat is unchanged and opens from the "Chat with ..." menu item or the Chat tab.
* Added a Help Center: manage categories and articles from new admin screens, with ordering and enable/disable controls; visitors get a searchable accordion view in the widget.
* Added optional "Live Chat with Human" menu item (WhatsApp, Messenger, Tawk.to, or a custom URL), configurable in the new Home Screen settings tab.

= 1.12.0 =
* Prior release.

== Upgrade Notice ==

= 1.13.0 =
Adds an Error Logs admin page. No breaking changes.
