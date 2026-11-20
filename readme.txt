=== Tedasuke Form Spam Guard ===
Contributors: tedasuke
Tags: spam, mw wp form, recaptcha, turnstile, contact form
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Spam protection for MW WP Form: a built-in check that needs no account, Google reCAPTCHA v3, or Cloudflare Turnstile.

== Description ==

This plugin adds spam protection to every form made with [MW WP Form](https://wordpress.org/plugins/mw-wp-form/). You do not need to edit your forms. Activate it and your forms are protected.

Choose one of three methods:

* **Built-in check** – works immediately, with no account and no outside service. It stops automated submissions that do not run JavaScript, that fill in a field people cannot see, or that are made faster than a person can type. It does not stop a determined attacker who drives a real browser; use reCAPTCHA or Turnstile for that.
* **Google reCAPTCHA v3** – invisible to visitors. Needs a site key and secret key from Google.
* **Cloudflare Turnstile** – usually invisible to visitors. Needs a site key and secret key from Cloudflare.

It is built for the way MW WP Form works:

* **Confirmation screens are fully supported.** The check runs when the visitor presses "Confirm" and again when they press "Send". Pressing "Back" never sends anything and is never blocked.
* **No timeouts while filling in a long form.** The check is done at the moment a button is pressed, not when the page loads, so it cannot expire while the visitor is typing.
* **No lost inquiries when Google or Cloudflare is down.** By default a submission is let through if the outside service cannot be reached. You can change this.
* **If keys are missing, forms stay protected.** When reCAPTCHA or Turnstile is selected but the keys are not filled in, the built-in check is used instead.
* **Adds nothing that expires to the page.** The plugin itself prints no nonce or time stamp into the form, so it does not make page caching any harder than MW WP Form already does.

The settings screen (Settings > Form Spam Guard) shows how many messages were sent, how many submissions were rejected, and the reason for the last rejection.

This plugin is not affiliated with or endorsed by the authors of MW WP Form, Google or Cloudflare.

= 日本語での説明 =

[MW WP Form](https://ja.wordpress.org/plugins/mw-wp-form/) で作ったすべてのフォームに、スパム対策を追加します。フォームの編集は不要で、有効化するだけで保護が始まります。

方式は 3 つから選べます。

* **内蔵チェック** – アカウントも外部サービスも不要で、すぐに使えます。JavaScript を実行しない自動送信、人には見えない入力欄を埋める送信、人には不可能な速さの送信を止めます。本物のブラウザを操作する手の込んだ攻撃までは止められないため、その場合は reCAPTCHA か Turnstile を使ってください。
* **Google reCAPTCHA v3** – 訪問者には見えません。Google で発行したサイトキーとシークレットキーが必要です。
* **Cloudflare Turnstile** – 多くの場合、訪問者には見えません。Cloudflare で発行したサイトキーとシークレットキーが必要です。

MW WP Form の動きに合わせて作っています。

* **確認画面に対応。**「確認画面へ」を押したときと「送信する」を押したときの両方で確認します。「戻る」で送信されたり、止められたりすることはありません。
* **長いフォームでも期限切れになりません。** 確認はページを開いたときではなく、ボタンを押した瞬間に行います。
* **Google や Cloudflare の障害時に問い合わせを取りこぼしません。** 外部サービスに接続できないときは、既定で送信を通します（変更できます）。
* **キーが未入力でも無防備になりません。** reCAPTCHA や Turnstile を選んでキーが空の場合は、内蔵チェックで保護します。
* **期限のある値をページに埋め込みません。** このプラグイン自体は、キャッシュされると困る値をフォームに出力しません。

設定画面（「設定」メニューの中にあります）で、送信された件数、拒否した件数、最後に拒否した理由を確認できます。

== External services ==

The built-in check does not contact any outside service.

If you select **Google reCAPTCHA v3**, this plugin uses the reCAPTCHA service provided by Google.

* On pages that show an MW WP Form form, the visitor's browser loads a script from `www.google.com`. Google receives the visitor's IP address and browser information, and may set cookies, as described in its policies.
* When a visitor presses a button on the form, your site sends the reCAPTCHA token produced in the visitor's browser, together with your secret key, to `https://www.google.com/recaptcha/api/siteverify` to check it. No form contents are sent.
* [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy)

If you select **Cloudflare Turnstile**, this plugin uses the Turnstile service provided by Cloudflare.

* On pages that show an MW WP Form form, the visitor's browser loads a script from `challenges.cloudflare.com`. Cloudflare receives the visitor's IP address and browser information, as described in its policies.
* When a visitor presses a button on the form, your site sends the Turnstile token produced in the visitor's browser, together with your secret key, to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to check it. No form contents are sent.
* [Cloudflare Website and Online Services Terms of Use](https://www.cloudflare.com/website-terms/), [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/)

Neither service is contacted unless you select it and enter its keys.

== Installation ==

1. Install and activate [MW WP Form](https://wordpress.org/plugins/mw-wp-form/).
2. Install and activate this plugin. Your forms are now protected by the built-in check.
3. Optional: go to Settings > Form Spam Guard to switch to Google reCAPTCHA v3 or Cloudflare Turnstile and enter your keys.
4. Send a test message from your own form to confirm that it arrives.

== Frequently Asked Questions ==

= Do I need to change my forms? =

No. Every form made with MW WP Form is protected automatically.

= Does it work with the confirmation screen? =

Yes. The check runs for "Confirm" and for "Send". "Back" is never checked and never sends anything.

= A real visitor says they cannot send the form. What should I check? =

Open Settings > Form Spam Guard and look at "Reason for the last rejection". A reason starting with `browser_` means the visitor's browser could not complete the check, for example because a script was blocked. For reCAPTCHA, try lowering the score threshold.

= What happens if Google or Cloudflare cannot be reached? =

By default the submission is let through, so that no inquiry is lost. You can choose to reject submissions instead.

= Does the built-in check store personal data? =

No. It stores only counters (how many submissions passed and were rejected), the reason code of the last rejection, and a short-lived use count for each ticket. None of these contain form contents, names, e-mail addresses or IP addresses.

= Can I leave one form unprotected? =

Yes, with a filter: `add_filter( 'spfmwf_protect_form', function ( $protect, $form_key ) { return 'mw-wp-form-123' === $form_key ? false : $protect; }, 10, 2 );`

== Changelog ==

= 0.1.0 =
* First release.
