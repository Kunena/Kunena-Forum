# Mail templates of Joomla for the e-mails of the forum

> **Label:** `feature` · **Since:** Kunena 8.0 · **For:** Administrators · **Issue:** [#6639](https://github.com/Kunena/Kunena-Forum/issues/6639)

The e-mails of the forum can be edited as mail templates in Joomla, in HTML or plain text.

The e-mails of the forum can be made from the **mail templates of Joomla** (System, Mail Templates). The subject and the text are edited
there, with tags like `{TOPIC}` and `{URL}`, in HTML and plain text.

## How it looks

![The mail templates of Kunena in the mail templates of Joomla](../images/admin-mail-templates.png)

## Templates

| Template | For |
| --- | --- |
| `com_kunena.subscription` | a reply or a new topic for the subscribers; also the e-mail to the author when a moderator approves the post |
| `com_kunena.moderator` | a new message for the moderators |
| `com_kunena.mention` | the e-mail to a mentioned user |
| `com_kunena.reportmessage` | a reported message |
| `com_kunena.digest` | the daily or weekly digest; the list of the posts is the tag `{POSTS}` |
| `com_kunena.ban` | the e-mail to a user who is banned |
| `com_kunena.unban` | the e-mail to a user who is unbanned |

The templates have a subject, a text and a modern HTML version. The words in the HTML are tags too, like `{LABEL_SUBJECT}`: every
member gets them in their own language.

In the e-mails about a ban, `{MESSAGE}` is the text of the Kunena configuration, which is the same for all languages. To say it in
another language, write your text in the template of that language in the place of `{MESSAGE}`.

With the option off, or when a template is missing, the e-mails are made as before.

## The mail format: show and send the HTML

The mail format of Joomla decides which version is sent, and which fields the form of a template has. A new Joomla site has
*Plaintext*: the HTML is then **not sent, and its field is not in the form**.

1. Go to *System* › *Mail Templates* and click **Options**.
2. Set **Mail Format** to *Both* and save.
3. Open a template of Kunena: the field **HTML Body** is below the text.

| Mail Format | Sent | Fields in the form |
| --- | --- | --- |
| Plaintext (default) | the text | Body |
| HTML | the HTML | HTML Body |
| Both (recommended) | the HTML, with the text for mail programs which do not show HTML | Body and HTML Body |

The mail format counts for all mails which Joomla makes from a mail template, also those for a new password: not only for the
e-mails of the forum. Joomla puts the HTML in its own layout, with the name of the site.

## Change a template

- A template is changed for one language. Joomla saves a copy for that language; the template of Kunena stays as it is.
- A copy does not change with an update of Kunena. Save a template only when you want to change it.
- **Reset To Default HTML Body** puts the HTML of Kunena back in the field (the subject and the text have such a button too); save
  the template after it.
- **Toggle Editor** below the field shows the code of the HTML.
- In the dark mode of the administrator some tags are hard to read in the editor. The mail itself has a white background.
- *Components* › *Kunena Forum* › *Tools* › *E-mail templates* shows each e-mail with sample data, in each language. It shows the HTML
  with every mail format.

## Options

![Use the mail templates of Joomla](../images/option-useMailTemplates.png)

| Option | Where | Default |
| --- | --- | --- |
| Use the mail templates of Joomla | Kunena configuration, *E-mails and notifications* › *Sending e-mails* | No |

---

[← All the new features of Kunena 8.0](../README.md)
