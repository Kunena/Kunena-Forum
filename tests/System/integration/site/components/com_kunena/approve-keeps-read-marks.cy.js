// The approval of a post marks the topic read for its author only: a moderator who approved a post (from the moderation list,
// without reading the topic) got the whole topic marked read, also the other replies which he never saw.
describe('Kunena approval: the read marks of the moderator', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const admin = 797;
  const ids = {};

  const message = (parent, hold, time) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'ci-user', 798, '', 'Cypress approve read ${stamp}', UNIX_TIMESTAMP() - ${time}, '127.0.0.2', 0, 0, ${hold}, 0, 0, 0, 0, 0, '')`,
  ).then((result) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${result.insertId}, 'A post.')`).then(() => result.insertId));

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress approve read ${stamp}', 0, 0, 0, 0, 0, 2, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 300, 798, 'x', '', 0, UNIX_TIMESTAMP() - 200, 798, 'x', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      message(0, 0, 300).then((first) => {
        message(first, 0, 200).then((reply) => {
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${first}, last_post_id = ${reply} WHERE id = ${ids.topic}`);
        });
        message(first, 1, 100).then((held) => {
          ids.held = held;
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
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  it('does not mark the topic read for the moderator', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ url: `${base}&view=topic&catid=3&id=${ids.topic}&mesid=${ids.held}&task=approve&${token}=1`, failOnStatusCode: false, followRedirect: false });
    });
    cy.then(() => cy.task('queryDB', `SELECT hold FROM #__kunena_messages WHERE id = ${ids.held}`)).its('0.hold').should('eq', 0);
    cy.then(() => cy.task('queryDB', `SELECT COUNT(*) AS n FROM #__kunena_user_read WHERE topic_id = ${ids.topic} AND user_id = ${admin}`)).its('0.n').should('eq', 0);
  });
});
