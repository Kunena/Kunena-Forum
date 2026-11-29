// The report of an author to stopforumspam.com is for the post of a user who is no admin or moderator: the check asked for a
// moderator of the whole forum only, so a moderator of another category was offered (his address, his e-mail address and his name
// would be sent to the service).
describe('Kunena StopForumSpam: the post of a moderator of a category', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};

  before(() => {
    // A key which is no key: the button is only shown, nothing is sent.
    cy.kunena_setOption('stopForumSpamKey', 'cypress-garbage').then((value) => {
      old.key = value ?? '';
    });
  });

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress spam ${stamp}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      cy.task(
        'queryDB',
        `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, 3, 'ci-user', 798, '', 'Cypress spam ${stamp}', UNIX_TIMESTAMP() - 60, '203.0.113.7', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
      ).then((message) => {
        ids.message = message.insertId;
        cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A post.')`);
        cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${topic.insertId}`);
      });
    });
    // ci-user moderates category 2 (not category 3 of the post).
    cy.task('queryDB', "INSERT INTO #__kunena_user_categories (user_id, category_id, role, allreadtime, subscribed, params) VALUES (798, 2, 1, 0, 0, '') ");
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
    cy.task('queryDB', 'DELETE FROM #__kunena_user_categories WHERE user_id = 798 AND category_id = 2');
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  after(() => {
    cy.kunena_setOption('stopForumSpamKey', old.key);
  });

  it('offers no report of the moderator', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=topic&catid=3&id=${ids.topic}`).its('body').then((body) => {
      expect(body, 'the post').to.contain('Cypress spam');
      expect(body, 'the button of the report').not.to.contain('reportspam');
    });
  });
});
