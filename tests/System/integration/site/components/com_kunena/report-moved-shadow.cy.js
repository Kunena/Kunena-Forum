// The report of a topic sends its first post to the moderators. The shadow of a moved topic stays in the old category and has the
// first post of the topic, which is in the new category now: a user who reads the old category (and not the new one) reported the
// shadow, and the post went to the moderators of the old category. The post itself must be readable.
describe('Kunena report: the shadow of a moved topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};

  const topic = (category, moved, subject) => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (${category}, '${subject}', 0, 0, 0, 0, 0, 1, 0, 0, 0, ${moved}, ${ids.first || 0}, UNIX_TIMESTAMP() - 60, 797, 'x', '', ${ids.first || 0}, UNIX_TIMESTAMP() - 60, 797, 'x', '', 0, '')`,
  );

  before(() => {
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.floodProtection = value;
    });
  });

  beforeEach(() => {
    // A category of the access level Special (3): ci-user does not read it.
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'Cypress staff ${stamp}', 'cypress-staff-${stamp}', '', '', '', '', '', 'joomla.level', 3, 1, 1, 8, 1, 99, 1, '{}', 'default')`,
    ).then((category) => {
      ids.category = category.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-staff-${stamp}', 'catid', ${category.insertId}, 0)`);
      topic(category.insertId, 0, `Cypress moved ${stamp}`).then((moved) => {
        ids.topic = moved.insertId;
        cy.task(
          'queryDB',
          `INSERT INTO #__kunena_messages (parent, thread, catid, name, userid, email, subject, time, ip, topic_emoticon, locked, hold, ordering, hits, moved, modified_by, modified_time, modified_reason) VALUES (0, ${moved.insertId}, ${category.insertId}, 'ci-admin', 797, '', 'Cypress moved ${stamp}', UNIX_TIMESTAMP() - 60, '127.0.0.2', 0, 0, 0, 0, 0, 0, 0, 0, '')`,
        ).then((message) => {
          ids.first = message.insertId;
          cy.task('queryDB', `INSERT INTO #__kunena_messages_text (mesid, message) VALUES (${message.insertId}, 'A post of the staff.')`);
          cy.task('queryDB', `UPDATE #__kunena_topics SET first_post_id = ${message.insertId}, last_post_id = ${message.insertId} WHERE id = ${moved.insertId}`);
          // The shadow in the public category 3, with the first post of the topic.
          topic(3, moved.insertId, `Cypress moved ${stamp}`).then((shadow) => {
            ids.shadow = shadow.insertId;
          });
        });
      });
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${ids.first}`);
    cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${ids.first}`);
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id IN (${ids.topic}, ${ids.shadow})`);
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-staff-${stamp}'`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${ids.category}`);
    ids.first = 0;
    // A report which went through (the code before the fix) is a topic of the plugin of the reports: it named ci-user in the lists
    // of the other specs (anonymous-posts).
    cy.task('queryDB', `SELECT id FROM #__kunena_topics WHERE subject LIKE 'Reported by ci-user:%' AND first_post_time >= ${Math.floor(stamp / 1000)}`).then((rows) => {
      rows.forEach(({ id }) => {
        cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
      });
    });
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  after(() => {
    cy.kunena_setOption('floodProtection', old.floodProtection);
  });

  it('does not send the post of the other category', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=topic&task=report`, form: true, body: { catid: 3, id: ids.shadow, reason: 'Spam', text: 'A report.', [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    cy.visit(`${base}&view=home`);
    cy.get('#system-message-container').should('not.contain', 'Report successfully sent');
  });
});
