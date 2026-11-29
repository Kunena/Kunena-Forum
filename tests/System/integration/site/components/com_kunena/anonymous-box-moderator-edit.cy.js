// The box "post as anonymous" of the edit form is for the author of the post: the save makes a post anonymous for its author only,
// so a moderator who edited the post of a member saw the box, ticked it, and the post was saved with the name of the member.
describe('Kunena edit form: the anonymous box of the post of another user', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, allowAnonymous, postAnonymous, params, iconset) VALUES (1, 'Cypress anon box ${stamp}', 'cypress-anon-box-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, 1, 0, '{}', 'default')`,
    ).then((category) => {
      ids.category = category.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-anon-box-${stamp}', 'catid', ${category.insertId}, 0)`);
      cy.task(
        'queryDB',
        `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (${category.insertId}, 'Cypress anon box ${stamp}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, UNIX_TIMESTAMP() - 60, 798, 'x', '', 0, '')`,
      ).then((topic) => {
        ids.topic = topic.insertId;
        cy.task(
          'queryDB',
          `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, ${category.insertId}, 'ci-user', 798, '', 'Cypress anon box ${stamp}', UNIX_TIMESTAMP() - 60, '127.0.0.2', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
        ).then((message) => {
          ids.message = message.insertId;
          cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A post of ci-user.')`);
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${topic.insertId}`);
        });
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-anon-box-${stamp}'`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${ids.category}`);
  });

  const form = () => cy.request(`${base}&view=topic&layout=edit&catid=${ids.category}&id=${ids.topic}&mesid=${ids.message}`).its('body');

  it('shows the box to the author and not to the moderator', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    form().should('contain', 'id="kanonymous"');
    cy.clearAllCookies();
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    form().then((body) => {
      expect(body, 'the edit form').to.contain('A post of ci-user.');
      expect(body, 'the anonymous box').not.to.contain('id="kanonymous"');
    });
  });
});
