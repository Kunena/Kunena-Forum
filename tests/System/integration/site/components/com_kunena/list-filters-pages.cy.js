// The links to the other pages of a list keep its filters. The address of the page keeps only the values made of letters and digits, so a
// language (en-GB), a subject with a colon or an "&", and a date of the search were not in the links: page 2 was a page of the whole
// list, or of the last year. And two pages of the same lists: "Reset" kept the language, the feed had no description and no image.
describe('Kunena lists: the filters on the other pages', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const subject = `Zq${stamp}: R&D`;
  const day = Date.UTC(2026, 9, 19, 12) / 1000;
  const user = 798;
  const topics = [];

  beforeEach(() => {
    [1, 2, 3].forEach((number) => {
      cy.task(
        'queryDB',
        `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, '${subject} ${number}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, ${day}, ${user}, 'x', '', 0, ${day}, ${user}, 'x', '', 0, '')`,
      ).then((topic) => {
        topics.push(topic.insertId);

        return cy.task(
          'queryDB',
          `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, 3, 'ci-user', ${user}, '', '${subject} ${number}', ${day}, '127.0.0.1', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
        ).then((message) => {
          cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'zqtext${stamp}')`);
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${topic.insertId}`);
        });
      });
    });
  });

  // The addresses of the links to the second page (start=1 with one item a page).
  const pageLinks = (html) => [...String(html).matchAll(/href="([^"]*[?&;](?:limit)?start=1(?:[&"][^"]*)?)"/g)].map((match) => decodeURIComponent(match[1].replaceAll('&amp;', '&')));

  it('keeps the subject and the author of a list of topics', () => {
    cy.request(`${base}&view=topics&layout=default&mode=default&sel=-1&limit=1&fq=${encodeURIComponent(subject)}&fauthor=ci-user`).then((page) => {
      const links = pageLinks(page.body);

      expect(links, 'links to page 2').not.to.have.length(0);
      links.forEach((link) => {
        expect(link, 'the subject').to.contain(`fq=${subject}`);
        expect(link, 'the author').to.contain('fauthor=ci-user');
      });
    });
  });

  it('keeps the day of a search', () => {
    cy.request(`${base}&view=search&query=zqtext${stamp}&limit=1&searchatdate=2026-10-19`).then((page) => {
      const links = pageLinks(page.body);

      expect(links, 'links to page 2').not.to.have.length(0);
      links.forEach((link) => expect(link, 'the day').to.contain('searchatdate=2026-10-19'));
    });
  });

  it('takes the language out of the address with "Reset"', () => {
    cy.request(`${base}&view=topics&layout=default&mode=default&flang=en-GB`).then((page) => {
      const reset = /<a[^>]*data-ktopics-reset[^>]*>/.exec(page.body);

      expect(reset, 'the link').not.to.eq(null);
      expect(reset[0]).not.to.contain('flang');
    });
  });

  it('gives the feed of the topics a description and an image', () => {
    ['topics', 'posts'].forEach((mode) => {
      cy.request(`${base}&view=topics&mode=${mode}&format=feed&type=rss`).then((feed) => {
        const channel = String(feed.body).split('<item>')[0];

        expect(channel, `the description (${mode})`).to.match(/<description>(?:<!\[CDATA\[)?\s*[^\s<\]]/);
        expect(channel, `the image (${mode})`).to.match(/<image>[\s\S]*<url>https?:\/\/[^<]+media\/kunena\/core\/images\/icons\/rss\.png<\/url>/);
      });
    });
  });
});
