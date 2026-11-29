// The link of a message opens its page also for a user who sees his own reply which waits for approval in the topic: the page shows
// it to him, the place of the message did not count it, and the link opened the page before the page of the message.
describe('Kunena permalinks: the own reply which waits for approval', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const old = {};
  const ids = {};

  const message = (parent, userid, hold, time, text) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'x', ${userid}, '', 'Cypress permalink ${stamp}', UNIX_TIMESTAMP() - ${time}, '127.0.0.2', 0, 0, ${hold}, 0, 0, 0, 0, 0, '')`,
  ).then((result) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${result.insertId}, '${text} ${stamp}')`).then(() => result.insertId));

  before(() => {
    cy.kunena_setOption('messagesPerPage', '2').then((value) => {
      old.perPage = value ?? null;
    });
  });

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress permalink ${stamp}', 0, 0, 0, 0, 0, 3, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 400, 797, 'x', '', 0, UNIX_TIMESTAMP() - 100, 797, 'x', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      // Published: first (400), second (200), third (100); the reply of ci-user which waits (300) is between the first and the second.
      message(0, 797, 0, 400, 'First post').then((id) => {
        ids.first = id;
        message(id, user.id, 1, 300, 'Waiting reply');
        message(id, 797, 0, 200, 'Second post').then((second) => {
          ids.second = second;
        });
        message(id, 797, 0, 100, 'Third post').then((third) => {
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${id}, last_post_id = ${third} WHERE id = ${ids.topic}`);
        });
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_read WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
  });

  after(() => {
    cy.kunena_setOption('messagesPerPage', old.perPage);
  });

  it('opens the page of the message', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    // The page of the user: first post, his reply | second post, third post.
    cy.then(() => cy.request(`${base}&view=topic&catid=3&id=${ids.topic}&mesid=${ids.second}`)).its('body').should('contain', `Second post ${stamp}`);
  });
});
