// A category of the group "Registered" only, with the secondary group the same group (the hint of the form: the same group
// disables it) and its default "with the child groups": the child groups of Registered read it (an Author), which the list of
// the categories, the notifications and the backend call "Registered only".
describe('Kunena category access: the primary group only, the same secondary group', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const name = `ci-author-${stamp}`;
  const ids = {};

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'Cypress registered only ${stamp}', 'cypress-registered-only-${stamp}', '', '', '', '', '', 'joomla.group', 0, 2, 0, 2, 1, 99, 1, '{}', 'default')`,
    ).then((category) => {
      ids.category = category.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-registered-only-${stamp}', 'catid', ${category.insertId}, 0)`);
      cy.task(
        'queryDB',
        `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (${category.insertId}, 'Cypress registered only ${stamp}', 0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP() - 60, 797, 'x', '', 0, UNIX_TIMESTAMP() - 60, 797, 'x', '', 0, '')`,
      ).then((topic) => {
        ids.topic = topic.insertId;
        cy.task(
          'queryDB',
          `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${topic.insertId}, ${category.insertId}, 'ci-admin', 797, '', 'Cypress registered only ${stamp}', UNIX_TIMESTAMP() - 60, '127.0.0.2', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
        ).then((message) => {
          ids.message = message.insertId;
          cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A post for the Registered group only ${stamp}.')`);
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${topic.insertId}`);
        });
      });
    });
    // A user of the group Author (a child group of Registered), with the password of ci-user.
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) SELECT 'CI Author', '${name}', '${name}@example.com', password, 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '' FROM #__users WHERE id = 798`,
    ).then((user) => {
      ids.user = user.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${user.insertId}, 3)`);
    });
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.message}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_read WHERE topic_id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${ids.topic}`);
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-registered-only-${stamp}'`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${ids.category}`);
    cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__kunena_sessions WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__session WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__users WHERE id = ${ids.user}`);
    cy.task('deleteRelativePath', 'cache/kunena');
  });

  const page = () => cy.request({ url: `${base}&view=topic&catid=${ids.category}&id=${ids.topic}`, failOnStatusCode: false }).its('body');

  it('is read by the group and not by its child groups', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    page().should('contain', `A post for the Registered group only ${stamp}`);
    cy.clearAllCookies();
    cy.doFrontendLogin(name, 'ci-user-17082005-x', false);
    page().should('not.contain', `A post for the Registered group only ${stamp}`);
  });
});
