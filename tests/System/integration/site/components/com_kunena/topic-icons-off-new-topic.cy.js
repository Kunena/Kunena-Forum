// With the topic icons turned off the forms offer no icon, and a new topic gets none: an icon sent with the post was saved (as a
// reply and an edit refuse it), shown as a label, and as the icon once the icons were turned on again.
describe('Kunena topic icons turned off: a new topic', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const subject = `Cypress icons off ${stamp}`;
  const ids = {};
  const old = {};

  beforeEach(() => {
    cy.kunena_setOption('topicIcons', '0').then((value) => {
      old.topicIcons = value ?? '1';
    });
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'Cypress icons off ${stamp}', 'cypress-icons-off-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, '{}', 'default')`,
    ).then((result) => {
      ids.category = result.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-icons-off-${stamp}', 'catid', ${result.insertId}, 0)`);
    });
    // The flood protection: the posts of the last minutes of the tests are moved out of its time.
    cy.task('queryDB', 'UPDATE #__kunena_messages SET time = time - 3600 WHERE time > UNIX_TIMESTAMP() - 600');
  });

  afterEach(() => {
    cy.kunena_setOption('topicIcons', old.topicIcons);
    cy.task('queryDB', `SELECT id FROM #__kunena_topics WHERE category_id = ${ids.category}`).then((rows) => {
      rows.forEach(({ id }) => {
        cy.task('queryDB', `DELETE x FROM #__kunena_messages_text AS x INNER JOIN #__kunena_messages AS m ON m.id = x.mesid WHERE m.thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE thread = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_read WHERE topic_id = ${id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${id}`);
      });
    });
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-icons-off-${stamp}'`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE category_id = ${ids.category}`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${ids.category}`);
    cy.kunena_fixUserCounters();
  });

  it('gives the topic no icon', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)?.[1] ?? 'x';

      return cy.request({
        method: 'POST',
        url: `${base}&view=topic&task=post`,
        form: true,
        body: { catid: ids.category, subject, message: `A topic with an icon ${stamp}.`, topic_emoticon: 1, [token]: '1' },
        failOnStatusCode: false,
        followRedirect: false,
      });
    });
    cy.then(() => cy.task('queryDB', `SELECT icon_id FROM #__kunena_topics WHERE category_id = ${ids.category}`)).then((rows) => {
      expect(rows, 'the topic').to.have.length(1);
      expect(Number(rows[0].icon_id), 'the icon').to.eq(0);
    });
  });
});
