# XGOne email template

`xgone-email.html` is a short marketing email that promotes https://constructionprojectmanagementsoftware.com/. It uses the landing page's style (navy hero, green buttons) but only keeps the hero, 4 key features, a demo call to action and the footer.

- Built with tables and inline styles, so it works in Gmail, Outlook and Apple Mail, and stacks to one column on mobile.
- The dashboard image loads from the live site (`https://constructionprojectmanagementsoftware.com/`), so keep `Dashboard4.jpeg` in `docs/`.
- `{{unsubscribe_url}}` is the unsubscribe link. When sending through the SendGrid API, set `tracking_settings.subscription_tracking.substitution_tag` to `{{unsubscribe_url}}` and SendGrid fills it in. In another tool, replace it with that tool's unsubscribe tag (for example `*|UNSUB|*` in Mailchimp).

To use it, open the file, copy all the HTML and paste it into your email tool's "custom HTML" editor. To preview, open the file in a browser.
