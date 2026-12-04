// The forum refuses a text which the same poster sent in the last minutes (a double click). Without IP tracking, and for anonymous posts,
// every poster without an account was the same one: the second visitor who wrote "Thanks!" was told that he had posted it already, and
// his reply was lost. Such a text is refused only in the same topic under the same name.
describe('Kunena visitors: the same text of two visitors', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Re: Cypress same ${stamp}`;

  const reply = (name) => {
    cy.clearCookies();
    cy.request(`${base}&view=topic&layout=reply&catid=3&id=9`).then((page) => cy.request({
      method: 'POST',
      url: `${base}&view=topic&task=post`,
      form: true,
      body: { catid: 3, id: 9, parentid: 10, authorname: name, email: '', subject, message: `Thanks ${stamp}!`, [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: '1' },
      failOnStatusCode: false,
      followRedirect: false,
    }));
  };
  const names = () => cy.task('queryDB', `SELECT name FROM #__kunena_messages WHERE subject = '${subject}' ORDER BY id`).then((rows) => rows.map((row) => row.name));

  before(() => {
    Object.entries({ pubWrite: '1', ipTracking: '0', floodProtection: '0' }).forEach(([name, value]) => cy.kunena_setOption(name, value).then((previous) => {
      old[name] = previous ?? null;
    }));
    cy.task('queryDB', 'SELECT params FROM #__kunena_categories WHERE id = 3').then((rows) => {
      old.params = rows[0].params;
      cy.task('queryDB', `UPDATE #__kunena_categories SET params = '${JSON.stringify({ ...JSON.parse(rows[0].params || '{}'), access_post: ['1', '2', '6', '8', '9'], access_reply: ['1', '2', '6', '8', '9'] })}' WHERE id = 3`);
    });
  });

  after(() => {
    cy.then(() => {
      cy.task('queryDB', `UPDATE #__kunena_categories SET params = '${old.params}' WHERE id = 3`);
      ['pubWrite', 'ipTracking', 'floodProtection'].forEach((name) => cy.kunena_setOption(name, old[name]));
    });
    cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE subject = '${subject}'`).then((rows) => rows.forEach(({ id }) => {
      cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${id}`);
    }));
    cy.task('queryDB', 'UPDATE #__kunena_topics t JOIN #__kunena_messages m ON m.id = 11 SET t.posts = 2, t.last_post_id = 11, t.last_post_userid = 798, t.last_post_guest_name = \'\', t.last_post_time = m.time WHERE t.id = 9');
    cy.kunena_fixCategoryCounters();
  });

  it('is posted for both, and once for a visitor who sends it twice', () => {
    reply(`Ann ${stamp}`);
    reply(`Bob ${stamp}`);
    reply(`Bob ${stamp}`);
    names().should('deep.equal', [`Ann ${stamp}`, `Bob ${stamp}`]);
  });
});
