=== Bone FAQ Manager ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

Manage FAQs in wp-admin and show them anywhere with a searchable, filterable accordion shortcode.

== Description ==

* FAQs menu in wp-admin: add/edit/delete questions (title = question, editor = answer).
* FAQ Categories become the filter buttons (Delivery, Orders, Returns...). Set each category's "Filter order" to control the button order.
* Use the "Order" field on each FAQ (also in Quick Edit) to control question order.
* Display with [bone_faq] in any page, post, widget, Elementor "Shortcode" widget or the block editor's Shortcode block.
* Live search across questions and answers, category filter pills, accessible accordion (native <details>), "Still have a question?" contact block.
* Optional FAQPage JSON-LD structured data.
* FAQs > Import / Export: bulk add or update FAQs from a CSV file (faq_id, faq_question, faq_answer, faq_category) and download all FAQs in the same format.
* Lightweight: no jQuery, no dependencies, CSS/JS (~8 KB unminified) load only on pages that use the shortcode.

== Installation ==

1. Zip the `bone-faq-manager` folder (or use the provided zip) and upload it in Plugins > Add New > Upload Plugin.
2. Activate.
3. Go to FAQs > Settings & Shortcode, set the contact button link and texts.
4. Add categories under FAQs > Categories, then add FAQs.
5. Place [bone_faq] where you want the FAQs to appear.

== Shortcode examples ==

[bone_faq]
[bone_faq category="delivery,orders" title="Delivery & orders" filters="no"]
[bone_faq theme="light" card="no" contact="no" eyebrow=""]
[bone_faq ids="12,45,7" search="no"]

The full list of options is on FAQs > Settings & Shortcode.

== CSV import ==

First row = column names. Rows without faq_id create new FAQs (faq_question and faq_answer required); rows with faq_id update that FAQ, and empty cells keep the current value. Separate several categories with | or a comma; missing categories are created. Export first to get the IDs.

faq_id,faq_question,faq_answer,faq_category
,Can I get my order delivered?,"Yes, we deliver across Adelaide.",Delivery
42,What is the delivery cost?,,Delivery | Orders

== Developer hooks ==

* bfaq_query_args (array $args, array $atts) - modify the FAQ WP_Query.
* bfaq_answer_html (string $html, WP_Post $post) - modify a rendered answer.
* bfaq_schema (array $data) - modify or disable (return false) the JSON-LD.
* shortcode_atts_bone_faq - standard WordPress filter for shortcode defaults.
