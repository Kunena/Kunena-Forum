// The page which moderates a topic has the icon of the topic chosen: the first icon (the default) was chosen, so every save of the
// page (a move, a new subject) gave the topic the default icon, and a topic marked as solved lost its mark.
describe('Kunena moderation: the icon of the topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress moderate icon ${stamp}', 8, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), 797, 'x', '', 0, UNIX_TIMESTAMP(), 797, 'x', '', 0, '')`,
    ).then((topic) => {
      ids.topic = topic.insertId;

      return cy.task(
        'queryDB',
        `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, 3, 'ci-admin', 797, '', 'Cypress moderate icon ${stamp}', UNIX_TIMESTAMP(), '127.0.0.1', 8, 0, 0, 0, 0, 0, 0, 0, '')`,
      );
    }).then((message) => {
      cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'x')`);
      cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${ids.topic}`);
    });
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
  });

  it('has the icon of the topic chosen', () => {
    cy.visit(`${base}&view=topic&layout=moderate&catid=3&id=${ids.topic}`);

    cy.get('input[name="topic_emoticon"][value="8"]').should('be.checked');
    cy.get('input[name="topic_emoticon"][value="0"]').should('not.be.checked');
  });

  // The radio buttons were "display: none": the focus skipped the icons, and a screen reader did not have them.
  it('has icons which can be chosen with the keyboard', () => {
    cy.visit(`${base}&view=topic&layout=moderate&catid=3&id=${ids.topic}`);

    cy.get('.kmoderate-topicIcons input[name="topic_emoticon"][value="8"]').should('have.attr', 'aria-label').and('not.be.empty');
    cy.get('.kmoderate-topicIcons input[name="topic_emoticon"][value="8"]').focus();
    cy.focused().should('have.value', '8');
  });
});
