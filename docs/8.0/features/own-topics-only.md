# Users see only their own topics (helpdesk)

> **Label:** `feature` · **Since:** Kunena 8.0 · **For:** Administrators · **Issue:** [#6758](https://github.com/Kunena/Kunena-Forum/issues/6758)

A category can work as a helpdesk: a user only sees the topics he started.

The setting **Users see only their own topics** in the category form turns a category into a helpdesk.

![The settings of a category](../images/admin-category-settings.png)

- Moderators of the category and administrators see all topics.
- Other users get no access to the topic and its messages. The topics are left out of the lists of topics, the search, the counts and the
  last post of the category.
- Nobody can post anonymously in the category, also when **Allow anonymous messages** is on: an anonymous topic has no author, so its
  starter could not open it again. The box is not in the forms there.
- The setting is kept in the parameters of the category (no database change).

---

[← All the new features of Kunena 8.0](../README.md)
