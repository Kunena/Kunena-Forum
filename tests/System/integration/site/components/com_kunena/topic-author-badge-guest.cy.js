// The badge "Topic author" is for a member who started the topic: in a topic started by a guest every guest (or anonymous) reply
// had it (the user 0 of the reply is the user 0 of the topic).
describe('Kunena topic page: the badge of the topic author with guests', () => {
  const stamp = Date.now();
  const ids = {};

  const message = (parent, time) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (${parent}, ${ids.topic}, 3, 'Guest ${time}', 0, '', 'Cypress guest badge ${stamp}', UNIX_TIMESTAMP() - ${time}, '127.0.0.2', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
  ).then((result) => cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${result.insertId}, 'A post of a guest ${stamp}.')`).then(() => result.insertId));

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress guest badge ${stamp}', 0, 0, 0, 0, 0, 3, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 300, 0, 'x', 'Guest 300', 0, UNIX_TIMESTAMP() - 100, 0, 'x', 'Guest 100', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;
      message(0, 300).then((first) => {
        message(first, 200);
        message(first, 100).then((last) => cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${first}, last_post_id = ${last} WHERE id = ${ids.topic}`));
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
  });

  it('gives no guest reply the badge', () => {
    cy.then(() => cy.request(`/index.php?option=com_kunena&view=topic&catid=3&id=${ids.topic}`)).then((page) => {
      const body = String(page.body);

      expect(body, 'the posts').to.include(`A post of a guest ${stamp}`);
      expect(body.split('Topic Author').length - 1, 'the badges of the topic author').to.eq(0);
    });
  });
});
