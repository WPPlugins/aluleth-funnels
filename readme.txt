=== Aluleth Funnels – Sales Funnel Builder & Order Bumps ===
Contributors: aluleth
Tags: sales funnel, funnel builder, order bump, checkout, woocommerce
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.13.10
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sales funnel builder for WooCommerce, FluentCart and Aluleth Commerce: sales and opt-in pages, checkouts, order bumps and upsells on a visual canvas.

== Description ==

Aluleth Funnels takes your visitors from one page to the next: a sales or opt-in page, a checkout made for one offer, then a thank-you page. You see the whole funnel on a canvas, with how many people visit each step and how many go on.

**The canvas**

* Every step of a funnel as a card with a picture of its page and three numbers, joined by arrows that show the share of people who go on (or buy).
* Drag a new step from the list onto the canvas, or add one on an arrow with its + button. Drag the steps where you want them or move them with the arrow keys; zoom, fit, tidy up in a row, undo, and a small map of the funnel.
* Click a step to open its settings beside the canvas. Everything also works without JavaScript.
* The same steps as a table, for small screens and screen readers.

**Ready-made funnels**

* 10 whole funnels to start from, each in its own look: a course launch, a video page, a free checklist, a webinar sign-up, a free guide with a small first offer, a physical product, a paid session, your store checkout, a monthly box and a digital download.
* Every template brings all its pages (sales or opt-in page, checkout with its order bump, one-click offer, thank-you page) and puts the funnel on the canvas.
* Made for the block editor and for Elementor, with their own blocks and widgets: every colour, size and text can be changed in the builder.
* Preview each page on a desktop, tablet or phone size before importing, and choose the colours (one of 8 colour sets or your theme's colours), the fonts and the store.
* Each page can also be used alone: give any step the design of a page from another template, in the colours of your funnel.
* The fonts come with the plugin and load from your own site (no font service). Texts in [brackets] and image places are there to be replaced; there are no invented reviews or numbers.

**Get started, or switch from another plugin**

* A setup assistant (Aluleth › Get started): your store and the payment methods that take one-click offers, your page builder, then your first funnel. You open it from the empty Funnels list, the Plugins screen or the settings: it never takes over the admin, installs nothing and sends nothing. Every step can be skipped.
* Import your funnels from CartFlows, FunnelKit or WPFunnels, even with that plugin switched off: their pages are copied in the same builder with their checkout, opt-in, next-step, offer and order parts swapped for ours, plus the products, coupon, order bumps, one-click offers and their paths. A check first says what each part becomes and what can't come over. The originals, stats and orders stay where they are; imported funnels start switched off.

**Steps are real pages**

* Each step is a page you edit with the block editor or Elementor (Elementor steps are real Elementor pages).
* Blank layout without the theme's menu and footer (fewer ways out of the funnel), or the theme's layout if you prefer.
* Blocks (and shortcodes for other builders): "Next step" button, opt-in form, the checkout, one-click offer buttons, order details, "Add to calendar" for a webinar or a call.
* Addresses like `/go/spring-course/`; the start of the address can be changed.

**Checkout for WooCommerce, FluentCart and Aluleth Commerce**

* A checkout step sells the products you choose (with quantities and an optional coupon), with the store's own checkout: taxes, shipping, coupons and payment methods work as usual. Payment fields come from your payment gateways; card numbers never reach this plugin.
* After payment the buyer goes to the next step of the funnel (usually the thank-you page), which shows what they ordered.
* With several products, the buyer gets all of them or chooses one; the buyer can change the quantity if you allow it.
* One or two columns, express pay buttons on or off, and for WooCommerce the fields of this checkout: last name, company, phone (required, optional or hidden) and the address only when something must be shipped.
* WooCommerce: works with the Checkout block and the classic checkout, and with its order tables (HPOS).
* Your store checkout: carts that are not in a funnel can use a funnel checkout too, with its order bump and thank-you page.

**Order bumps**

* Up to 5 order bumps per checkout, each one more product with a tick box: shown together, in the order you choose. A bump adds its product, or replaces the products of the checkout (an upgrade or a bundle).
* Each bump: at the store price, a percentage or an amount off, or a fixed price. Five looks (including your theme's colours and the colours of the template) and three places (above the pay button, after the contact fields, in the order summary).
* It is added to the order before payment, so it works with every payment method. The bump price only applies in its own checkout, one item at a time; prices are always worked out on your site, never taken from the browser.
* See how often it is taken and what it added.

**One-click upsell**

* Up to 10 one-click offers per funnel right after payment: the buyer clicks "Yes, add it to my order" and it is charged to the payment they just made, without filling in anything again.
* Each answer can lead to its own step: "No thanks" can lead to a cheaper offer (a downsell) and buyers who can not be charged to another page, or everyone goes straight on.
* FluentCart with PayPal: when the buyer pays with their PayPal account, PayPal asks them to keep it for your shop (FluentCart's own PayPal support), and the offer is charged to it through FluentCart. Card buyers are never asked to make a PayPal account. The offer is a separate order, linked to the first one and refunded on its own.
* Buyers who paid in a way that can not be charged again (card, cash on delivery, Paddle…) never see a dead end: they skip the offer page, and the canvas counts them as skipped. Funnels › Settings shows which of your payment methods work.
* WooCommerce with WooCommerce PayPal Payments: the same, through PayPal Payments' own connection to PayPal (your PayPal account must allow keeping buyers' accounts, also called vaulting or reference transactions; the payment check tells you). The offer is a separate WooCommerce order, refunded on its own.
* Aluleth Commerce with Stripe (Aluleth Commerce 0.3.20 or newer): when an offer follows the checkout, Stripe keeps the buyer's card (or Apple Pay, Google Pay…) for that one order, and the checkout says so. The offer is a separate Aluleth Commerce order charged to it with no payment page, and Stripe forgets the card when no offer can follow (a few hours later at the latest). Payments the bank wants the buyer to confirm (3-D Secure) are not charged: the buyer goes on as for a refused card. A download offered to a consumer has its "give up my right of withdrawal" box on the offer page. Delivery is worked out by the store and shown in the total; the amount is checked again at the click.
* Stripe in WooCommerce and FluentCart, and WooPayments, come in a next version.
* Prices and tax: the offer is priced and taxed like the product in the buyer's cart, at the address of the order just paid. A buyer who was tax exempt for that order (for example with a VAT number, in WooCommerce) is tax exempt for the offer too. The offer page shows what is charged, tax included. No shipping is added: a physical product offered after payment ships with the first order.

**Opt-ins**

* The opt-in form makes the visitor a contact (with a consent tick box for marketing emails and an optional tag), then sends them to the next step.
* A field robots fill in and a limit per connection keep spam out.

**Numbers**

* Visits, people who went on, sign-ups, orders and revenue of every step, for the last 7 days, 30 days or 12 months.
* A visit counts once per browser session and step. Bots, link previews and your own team are not counted.

**Ad pixels**

* Meta (Facebook, Instagram), Google (Analytics 4 and Google Ads) and TikTok pixels on funnel pages only, set once for the site; a funnel can use its own pixels, or none.
* Each pixel loads only after the visitor allows it in your cookie banner (any banner that uses the WP Consent API: Complianz, CookieYes, Cookiebot, iubenda…): Meta, TikTok and Google Ads need "marketing", Google Analytics "statistics". Google Consent Mode is set for you. Without a banner the pixels stay off, unless you say no visitor of your site needs one.
* The funnel's events in each platform's words: page seen, sales page seen, sign-up, checkout, order bump added, purchase (once paid, with the order number as its id, sent once; each one-click offer is a purchase of its own).
* You and your logged-in team, robots and link previews are never tracked. If your site already loads a pixel, choose "Already on my site" and only the funnel's events are added.

**Works with the other Aluleth plugins**

* Buyers and people who sign up become contacts, with the funnel on their timeline; Aluleth CRM can start automations from it.

Aluleth Funnels Pro, a separate plugin, adds more ready-made funnels (new ones with each update), makes every template for Bricks, Divi, Breakdance and Oxygen too, adds conditions to one-click offers and order bumps, A/B tests of any step (up to 4 versions, at the same address), full numbers of each funnel, and sends the purchases to Meta, Google and TikTok from your server too.

== Installation ==

1. Install and activate the plugin.
2. Open the setup assistant from the Funnels screen (optional), or go to Aluleth › Funnels › New funnel and pick a template, import your funnels from another plugin, or start blank. Preview it, choose its colours, fonts, store and page builder, then import it.
3. On the canvas, choose the product of the checkout step (and of the one-click offer), write your texts in the pages, then turn the funnel on.

== Frequently Asked Questions ==

= Do I need a store plugin (WooCommerce, FluentCart or Aluleth Commerce)? =

Only to sell. Funnels that collect leads (opt-in steps) work without a store.

= Can I bring my funnels from CartFlows, FunnelKit or WPFunnels? =

Yes, in Funnels › New funnel › Import from another plugin. The import reads their data from your database (the other plugin can be on or off) and makes Aluleth funnels, switched off, with copies of the pages. Pages made with Bricks, Oxygen or Breakdance get our starter pages instead. Order bumps and offers of their Pro add-ons come over when their data can be read; anything that can't is listed in the check.

= Are funnel pages cached? =

No. They ask page-cache plugins not to cache them, so every visitor gets their own checkout.

= What does the plugin store about visitors? =

A session cookie with the numbers of the funnel steps seen in this browser session (no identifier; it is deleted when the browser closes), to count each visit once. After an opt-in, a second session cookie, `alfn_vis` (signed), keeps the contact's number and their answer to the opt-in question for this visit, so the next steps can use them. People who sign up or buy become contacts in your own database.

== External services ==

Aluleth Funnels sends nothing to us and, with its settings as they are after install, contacts no outside service. Funnels, their numbers, contacts and funnel orders stay in your WordPress database. The services below are used only when you turn them on, or when a visitor clicks a link.

= Ad pixels (off until you add them) =

In Funnels › Settings › Tracking (or in one funnel's settings) you can add the ids of your own ad accounts. Funnel pages then load the platform's script in the visitor's browser and send it the funnel's events: page seen, sales page seen, sign-up, checkout started, order bump added and purchase once paid (with the order value, the currency, the ids, names, quantities and prices of the products, and an event id so a purchase is counted once). Nothing loads and nothing is sent before the visitor allows it in your cookie banner (WP Consent API): Meta and TikTok and Google Ads need "marketing", Google Analytics needs "statistics". Without a cookie banner the pixels stay off, unless you say no visitor of your site needs one.

* Meta Pixel (Facebook, Instagram): script from `connect.facebook.net`. [Terms](https://www.facebook.com/legal/terms/businesstools), [Privacy policy](https://www.facebook.com/privacy/policy/).
* Google Analytics 4 and Google Ads: script from `www.googletagmanager.com` (gtag.js), with Google Consent Mode. [Terms](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).
* TikTok Pixel: script from `analytics.tiktok.com`. [Terms](https://ads.tiktok.com/i18n/official/policy/business-products-terms), [Privacy policy](https://www.tiktok.com/legal/page/global/privacy-policy/en).

= Add to Google Calendar link =

The thank-you page of a webinar or event funnel can show an "Add to Google Calendar" link. Nothing is sent until the visitor clicks it; the click opens `calendar.google.com` with the event's title, date, description and place in the address. [Terms](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).

= Payments =

Checkouts and one-click offers are paid through your store plugin (WooCommerce, FluentCart or Aluleth Commerce) and the payment methods you set up there, like any other order of your store. Aluleth Funnels contacts no payment service itself.

= Shared Aluleth screens =

Aluleth Funnels comes with the screens shared by all Aluleth plugins (Aluleth › Settings and Aluleth › Connections). They are mostly used by Aluleth Forms and the other Aluleth plugins. None of the services below is contacted unless you paste your own key or address in one of these screens. With Aluleth Funnels alone, that is only when you click a "Save and check", "Connect" or "Send a test" button there, and, once captcha keys are saved, when you open Aluleth › Settings › Security: it shows the service's test check, which loads its script in your browser.

* Mailchimp (`*.api.mailchimp.com`), email marketing. When you connect your account in Aluleth › Connections, your API key is sent to read your lists, tags and fields. [Terms of use](https://mailchimp.com/legal/terms/), [Privacy policy](https://www.intuit.com/privacy/statement/).
* Brevo (`api.brevo.com`), email marketing. Same use and data as Mailchimp. [Terms of use](https://www.brevo.com/legal/termsofuse/), [Privacy policy](https://www.brevo.com/legal/privacypolicy/).
* MailerLite (`connect.mailerlite.com`), email marketing. Same use and data. [Terms of service](https://www.mailerlite.com/legal/terms-of-service), [Privacy policy](https://www.mailerlite.com/legal/privacy-policy).
* Kit (`api.kit.com`), email marketing. Same use and data. [Terms of service](https://kit.com/terms), [Privacy policy](https://kit.com/privacy).
* Mautic, marketing automation that you host yourself: the address of your own Mautic and its API user, sent only to that address. [Mautic privacy policy](https://mautic.org/privacy-policy/).
* Telegram (`api.telegram.org`), messaging. When you connect a bot, its token is sent to read the bot's name and the chats that wrote to it. [Terms of service](https://telegram.org/tos), [Privacy policy](https://telegram.org/privacy).
* Discord (`https://discord.com/api/webhooks/…`; the `discordapp.com`, `canary.discord.com` and `ptb.discord.com` forms of the same address are accepted), chat. A message is posted to the channel webhook address you paste, and nowhere else. It is sent only when another Aluleth plugin sends an alert (for example, with Aluleth Forms, a new form entry with its answers and a link to it), or when you click "Send a test" (a sample message with no personal data). Aluleth Funnels alone sends no message to Discord. [Terms of service](https://discord.com/terms), [Privacy policy](https://discord.com/privacy).
* Slack (`https://hooks.slack.com/services/…`), chat. Same use and data as Discord, to the Slack webhook address you paste. [Terms of service](https://slack.com/terms-of-service/user), [Privacy policy](https://slack.com/trust/privacy/privacy-policy).
* Your own webhook addresses receive the same kind of message, only when another Aluleth plugin sends one or when you click "Send a test".
* Captcha services, in Aluleth › Settings › Security: "Save and check the keys" sends your secret key and a test answer to the service you chose, to tell you whether the keys work. Cloudflare Turnstile (`challenges.cloudflare.com`, for the test check and the key check): [Terms of use](https://www.cloudflare.com/website-terms/), [Privacy policy](https://www.cloudflare.com/privacypolicy/). hCaptcha (`js.hcaptcha.com` for the test check, `api.hcaptcha.com`): [Terms of service](https://www.hcaptcha.com/terms), [Privacy policy](https://www.hcaptcha.com/privacy). Google reCAPTCHA (`www.google.com/recaptcha`, for the test check and the key check): [Terms of service](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy). CleanTalk (`moderate.cleantalk.org`), a short test message with your access key: [Terms of service](https://cleantalk.org/publicoffer), [Privacy policy](https://cleantalk.org/privacy). These services check visitors only on the forms of Aluleth Forms; Aluleth Funnels adds no captcha to your pages.
* PayPal: the Payments settings and the PayPal code are only used with Aluleth Forms; they are hidden and never run with Aluleth Funnels alone. [User agreement](https://www.paypal.com/webapps/mpp/ua/useragreement-full), [Privacy statement](https://www.paypal.com/webapps/mpp/ua/privacy-full).

== Privacy ==

Aluleth Funnels sends nothing to us. When you set ad pixels (Funnels › Settings › Tracking), funnel pages load the scripts of those platforms and send them the funnel's events, but only after the visitor allows it in your cookie banner: Meta (https://www.facebook.com/privacy/policy/), Google (https://policies.google.com/privacy) and TikTok (https://www.tiktok.com/legal/page/global/privacy-policy/en). Add them to your privacy policy and your cookie banner. The plugin keeps the visitor's choice at payment with the funnel order (statistics and marketing, nothing else). Two short cookies of its own help: `alfn_px` (for the browser visit: purchases already sent, so none is sent twice) and `alfn_lead` (10 minutes: a sign-up to send on the next page). A one-click offer is charged by your store's own payment code (for example FluentCart's PayPal), with your payment provider, like any other payment of your store. Contacts and funnel orders stay in your WordPress database; the personal data export and erase tools of WordPress cover them.

== Credits ==

The templates use these fonts, under the SIL Open Font License 1.1 (see assets/fonts/LICENSE.txt): Manrope, Instrument Sans, Jost, DM Sans, Ysabeau Office, Outfit and Bricolage Grotesque.

== Changelog ==

= 0.13.10 =
* One-click offers with Aluleth Commerce and Stripe (needs Aluleth Commerce 0.3.20): the card is kept for the order, the offer is a second order charged to it, with the same safety as the other stores (one answer per order and offer, tied to the buyer's browser, a later check when Stripe does not answer, never charged twice). The offer page shows the total with delivery, the withdrawal box of a download and the store's terms. Offer carts do not count as carts left behind.
* Offer pages: a store can ask for something before a "yes" is charged (filter `aluleth_funnels_offer_fields` and a store's `offer_confirm()`); "No thanks" never waits for a box to be ticked.

= 0.13.9 =
* Other page builders can be chosen for a funnel: a builder plugin adds itself to the list (filter `aluleth_funnels_builders`) and gives new steps their starter content (action `aluleth_funnels_step_added`). Aluleth Builder uses them.

= 0.13.8 =
* Aluleth Commerce as a store: checkout steps drawn from the step's own cart (options and order bumps priced by the store), a "Your store checkout" step that replaces the Aluleth Commerce checkout page, paid and refunded orders counted in the funnel numbers, and a thank-you step that shows the bank details of bank transfer orders. One-click offers after payment are not available with Aluleth Commerce yet (they need saved payment methods).

= 0.13.7 =
* Up to 5 order bumps per checkout and up to 10 one-click offers per funnel, and each answer to an offer ("no thanks", payment that can not be taken) can lead to its own step, such as a downsell. An order bump can replace the products of its checkout (an upgrade or a bundle).
* The answer to a one-click offer is also checked with a WordPress nonce.
* The store checkout and thank-you output shown in step pages is escaped with an allowlist made for checkout forms.
* The template buttons get the address of the next step through WordPress's template output buffer.
* Contact import files of the shared screens are plain CSV files in the plugin's own folder of the uploads folder (wp-content/uploads/aluleth-funnels/imports), closed to web requests and deleted a week after the import.
* Shared Aluleth core 0.18.8.

= 0.13.6 =
* The setup assistant and the With AI tab say that AI funnels sell WooCommerce products and need WooCommerce; FluentCart funnels and funnels without a store start from a template or a blank funnel. Without WooCommerce, the AI choice of the setup assistant is off and says why.

= 0.13.5 =
* WooCommerce one-click offers: a buyer who was tax exempt for the order just paid (for example with a VAT number) is tax exempt for the offer too: no tax on the offer page, the offer's order or the payment. The offer's order keeps the exemption when WooCommerce recalculates it.
* WooCommerce one-click offers are priced as WooCommerce prices the product in the buyer's cart, also with prices entered with tax for a buyer outside the shop's country. When prices are shown before tax, the offer page also shows the total charged with its tax.

= 0.13.4 =
* One-click offers are taxed like the product in your store (WooCommerce taxes and tax classes, FluentCart taxes) at the buyer's address; when your shop shows prices before tax, the offer says so.
* An unpaid order cancelled by the store (for example when the stock hold ends) still counts if its payment arrives later.
* Answers to two offers recorded at the same moment are both kept; an order recorded twice at the same moment is told to other plugins once.
* A buyer who declines an offer is never sent the "yes" way, even when something goes wrong while the answer is saved.
* Sign-up and cart limits hold when many requests arrive at the same moment.
* Order bump texts and offer notes are shortened by characters, not bytes; the plugin no longer needs the PHP mbstring extension. Contact import files of the shared screens can no longer be opened from their address on any server.
* Deleting Aluleth Funnels while the complete Aluleth Funnels Pro is installed keeps the funnels, offers and settings: Aluleth Funnels Pro includes this plugin and keeps using them.

= 0.13.3 =
* Plugin header: the author link now points to the WordPress.org profile.
* Shared Aluleth core 0.18.4.

= 0.13.2 =
* Funnel canvas: on short screens the "Add a step" panel scrolls instead of running under the map.

= 0.13.1 =
* Security tokens are checked before any value of a form is read (admin actions, canvas, opt-in form, FluentCart checkout parts).
* The markup of the screens and checkout parts goes through WordPress's HTML filter before it is shown.
* The template preview loads its styles the WordPress way.

= 0.13.0 =
* New: setup assistant (store and payment check, page builder, first funnel, finishing touches), opened from the empty Funnels list, one Plugins-screen notice that can be hidden, or the settings. Never on activation.
* New: import funnels from CartFlows, FunnelKit and WPFunnels: pages copied in their builder with our parts, products, coupon, order bumps, one-click offers and paths; a check before importing; imported funnels start switched off.
* New Funnel screen: tabs for templates, AI (Aluleth Funnels Pro) and import.
* The page builder chosen in the assistant is used for new funnels.

= 0.12.0 =
* Hooks for Aluleth Funnels Pro's checkout in steps and extra checkout fields (layouts, screen sections, the Checkout block of a step, the classes of the checkout box).

= 0.11.0 =
* Opt-in question: the opt-in form can ask one question with 2 to 6 answers (block settings, or question="…" choices="A|B" in the shortcode). The answer is saved with the sign-up on the contact's timeline.
* Steps without a page (Aluleth Funnels Pro's conditions) send visitors straight on; a one-click offer can come after them.
* Hooks for Aluleth Funnels Pro's conditions and emails.

= 0.10.0 =
* New: ad pixels of Meta, Google (Analytics 4 and Google Ads) and TikTok on funnel pages, after the visitor's consent (WP Consent API, Google Consent Mode), with the funnel's events (page seen, sales page seen, sign-up, checkout, order bump added, purchase once paid); Funnels › Settings › Tracking, and each funnel's own pixels (or none) from its canvas.
* Change: funnel orders keep the visitor's consent at payment (DB 0.7.0).
* Fix: the tick boxes of the settings screen were drawn as wide boxes.
* New for developers: actions `aluleth_funnels_order_created`, `aluleth_funnels_order_paid`, `aluleth_funnels_order_refunded`, `aluleth_funnels_lead`, `aluleth_funnels_tracking_platform`, `aluleth_funnels_tracking_saved`; filters `aluleth_funnels_tracking_config`, `aluleth_funnels_tracking_consent`, `aluleth_funnels_consent_banner`; the event `alfn:tracked` in the page.

= 0.9.0 =
* Change: orders made in a funnel keep the payment method the store recorded and the buyer's answer to each one-click offer (for the numbers of Aluleth Funnels Pro); the method of older orders is read from the store, a few at a time, in the admin.
* New for developers: filter `aluleth_funnels_order_visit`, actions `aluleth_funnels_visit_counted`, `aluleth_funnels_head_links`, `aluleth_funnels_numbers_forgotten`.

= 0.8.0 =
* Change: ready for A/B tests of steps (Aluleth Funnels Pro): a step can have versions shown at its address; their numbers count for the step on the canvas; orders keep the version the buyer saw.
* Change: deleting a step or a funnel also deletes the versions of its steps.
* Change: a thank-you page that leads on to a next step now counts the visitors who go on (like sales pages).
* New for developers: filters `aluleth_funnels_serve_step`, `aluleth_funnels_order_ab`, `aluleth_funnels_node_classes`, `aluleth_funnels_error_texts`, `aluleth_funnels_done_texts`, actions `aluleth_funnels_panel_after`, `aluleth_funnels_node_extra`, `aluleth_funnels_screen_{view}`.

= 0.7.0 =
* Change: the order bump settings, the checkout and the numbers are ready for several bumps per checkout.
* Change: each bump order records which bumps were shown and what each one added.
* New for developers: filters `aluleth_funnels_bump_limit`, `aluleth_funnels_bumps_shown`, `aluleth_funnels_bump_rules`, `aluleth_funnels_bump_saved`, action `aluleth_funnels_bump_fields`.

= 0.6.0 =
* Change: the steps list shows where the buyers of an offer go when they say no or can not be charged.
* Change: the payment method kept for one-click offers is forgotten only once no other offer can follow.
* New for developers: filters `aluleth_funnels_offer_routes`, `aluleth_funnels_offer_next`, `aluleth_funnels_offer_show`, `aluleth_funnels_step_kind`, `aluleth_funnels_step_short` and `aluleth_funnels_step_placed`, actions `aluleth_funnels_step_panel` and `aluleth_funnels_step_saved`, used by Aluleth Funnels Pro for its offers.

= 0.5.3 =
* Change: the template library says which page builders Aluleth Funnels Pro adds today (Bricks, Divi, Breakdance and Oxygen).

= 0.5.2 =
* Change: the template library says which page builders Aluleth Funnels Pro adds today (Bricks and Divi).

= 0.5.1 =
* New for developers: filters `aluleth_funnels_edit_url` and `aluleth_funnels_blank_layout`, actions `aluleth_funnels_step_designed` and `aluleth_funnels_step_copied`, used by Aluleth Funnels Pro for its page builders.
* Change: lists with ticks in Bricks and other builders use the template styles.
* Change: a copied funnel keeps its page builder; notices of other plugins show above the funnel screens.
* Change: the template library says what Aluleth Funnels Pro adds today.

= 0.5.0 =
* New: template library with 10 whole funnels (every page, the checkout with its order bump, the one-click offer, the thank-you page), for the block editor and Elementor. Filters by goal, builder and look; preview on desktop, tablet and phone; choose the colours, fonts and store before importing.
* New: give any step the design of a page from a template ("Design" on each step), in the colours of the funnel. A step you add to a funnel made from a template gets a matching page.
* New: the canvas shows each step as a card with a picture of its page and its numbers, the share of people going on on each arrow, a + on each arrow to add a step, steps dragged in from the list, zoom, fit, tidy up, undo and a small map. Step settings open beside the canvas.
* New: fonts that come with the plugin, loaded from your site (block editor and Elementor).
* New: order bump look "colours of the template", and the template colours for the opt-in form, the offer box and the order details.

= 0.4.2 =
* Change (WooCommerce PayPal Payments): in funnel checkouts, PayPal's "card" express button is left out when PayPal Payments' card form is on (its form was squeezed into the express area); buyers pay by card with the card form below.

= 0.4.1 =
* Fix (WooCommerce): a buyer who buys again in the same visit gets a new funnel checkout (the second order was not counted in the funnel).
* Fix (WooCommerce): after a funnel purchase, what was bought no longer stays in the shop cart.

= 0.4.0 =
* New: one-click upsells on WooCommerce with WooCommerce PayPal Payments (PayPal account button; buyers who use the card button never have to make a PayPal account).
* New: the payment check tells you what PayPal Payments still needs (connection, PayPal turned on, vaulting).

= 0.3.2 =
* Change: with PayPal, the account is kept for the one-click offer only when the buyer pays with the PayPal account button. Buyers who pay by card are never asked to make a PayPal account; they skip the offer.

= 0.3.1 =
* Fix: buyers whose payment is not taken at once (bank transfer, cash on delivery) now reach the thank-you page with their order details when the funnel has a one-click offer.

= 0.3.0 =
* New: one-click upsell step (one per funnel): an offer after payment, charged to the payment just made. FluentCart with PayPal first.
* New: payment check in Funnels › Settings, and "skipped" numbers for buyers who can not be charged in one click.
* New: the thank-you page lists what was added in one click.
* Change: the Funnels screen counts offer orders in revenue, not as extra orders.
* Fix: blank step pages keep a side margin on phones.

= 0.2.1 =
* Fix: FluentCart store checkout now pays the shopper's own cart (kept in FluentCart's cookie) instead of an empty checkout.

= 0.2.0 =
* New: order bump in every checkout step (price, look, place, numbers), for WooCommerce and FluentCart.
* New: the buyer can choose one of the products, or change the quantity.
* New: one or two columns, express pay buttons on or off, and the fields of each WooCommerce checkout.
* New: use a funnel checkout as your store checkout (WooCommerce and FluentCart), and a "Your store checkout" starter.
* New: Elementor steps start as real Elementor pages; "Add to calendar" block for thank-you pages.
* Fix: Aluleth popups and top bars no longer show on checkout and thank-you steps.

= 0.1.1 =
* Fix: the "Revenue from funnels" tile on the Funnels screen now adds up the revenue of the funnels.

= 0.1.0 =
* First version: funnels on a visual canvas, sales, opt-in, checkout and thank-you steps, checkout for WooCommerce and FluentCart, numbers of every step.
