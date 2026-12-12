# Structured data and social tags

> **Label:** `feature` · **Since:** Kunena 8.0 · **For:** Administrators

The pages of the forum tell the search engines and the social sites what they show.

- **Structured data (JSON-LD).** A topic is a `DiscussionForumPosting` of schema.org: its first post (headline, text, author with
  the address of the profile, dates, an image of the post, the numbers of replies, views and thank yous), and the replies of the
  page as `comment`, in the order of the page. On every page of a long topic the posting has the address of the topic; the comments
  are only the replies of that page. A profile is a `ProfilePage` of a `Person` (name, address, the avatar which the user gave, the
  personal text or else the signature, the number of posts, and the date of the registration where the forum shows it).
- **Open Graph and X card tags** on the index, the categories, the topics and the profiles: title, description, address, type, the
  name of the site, an image with its width and height (for an image of the site), `article:published_time` and
  `article:modified_time` for a topic. A topic with an image of its own gets the large card of X (`summary_large_image`).

Only what a guest may read is given: nothing of a category which guests may not read, of a post which waits for approval or was
deleted, of a hidden part of a post (`[hide]`, `[confidential]`, `[private]`), of the replies which are hidden for guests, or of a
profile which guests may not see. The username with which a user logs in is never given. A page which guests may not read keeps its
title and its address only.

The data follows the documentation of Google:
[discussion forum](https://developers.google.com/search/docs/appearance/structured-data/discussion-forum) and
[profile page](https://developers.google.com/search/docs/appearance/structured-data/profile-page).

## Options

| Option | Where | Default |
| --- | --- | --- |
| Structured data for the search engines | Kunena configuration, *General* › *Search engines and URLs* | Yes |
| Open Graph and X card tags | Kunena configuration, *General* › *Search engines and URLs* | Yes |

---

[← All the new features of Kunena 8.0](../README.md)
