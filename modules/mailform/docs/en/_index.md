<!-- tiger:doc
title: Contact Form
order: 47
visibility: admin
-->

# Contact Form

Give visitors a way to write to you without putting your email address on the page. Messages are emailed
to you and kept in an inbox under **Contact Form** in the admin sidebar.

## Turn it on

1. Open **Contact Form** in the admin sidebar.
2. Under **Where messages go**, enter the address that should receive messages, and **Save**.

Visitors never see that address. Until one is set, the form doesn't appear anywhere on your site, so it
can't take messages nobody receives. Clearing the address takes the form off the site again.

## Put the form on a page

Add the shortcode to any page or post:

```
[mailform]
```

It shows name, email, subject and message fields. You can change the wording and fields:

```
[mailform title="Write to us" intro="We usually reply within a day." button="Send"]
[mailform subject="no"]          hide the subject field
[mailform subscribe="yes"]       add an "also subscribe me to the newsletter" box
[mailform form="casting"]        name the form, so you can tell several apart in the inbox
```

The newsletter box only appears when the **Newsletter** module is on. Ticking it signs the person up the
usual way: they get a confirmation email and are only added once they confirm.

## When a message arrives

You get an email with the visitor's name, address and message. **Reply** to that email and your answer
goes straight to them.

Every message is also kept in the inbox, including any whose email didn't go out (shown as **Not emailed**),
so nothing is lost if your site's mail is down. Mark a message **handled** when you've dealt with it, or
delete it.

## Spam protection

The form has a hidden trap field and a check for forms submitted faster than a person could type, and it
limits how many messages one visitor can send in ten minutes. If your site has reCAPTCHA switched on
(Settings), the form uses it too.

## Using your own form design

A theme can keep its own form markup and post to the site instead of using the shortcode. See
`/api/guide` ("Public forms") for the endpoint and field names.
