// A visitor has no private part in his posts (there is nobody to show it to again), but the editor had its tab for him. A post with a
// text in that tab only was saved as a post without any text, and what he had written was nowhere. There is no tab for him, and a
// post without a public text is refused.
describe('Kunena private part: not for the visitors', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const subject = `Re: Cypress guest private ${stamp}`;

  before(() => {
    Object.entries({ pubWrite: '1', privateMessage: '1', floodProtection: '0' }).forEach(([name, value]) => cy.kunena_setOption(name, value).then((previous) => {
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
      ['pubWrite', 'privateMessage', 'floodProtection'].forEach((name) => cy.kunena_setOption(name, old[name]));
    });
    cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE subject = '${subject}'`).then((rows) => rows.forEach(({ id }) => {
      cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${id}`);
    }));
    cy.task('queryDB', 'UPDATE #__kunena_topics t JOIN #__kunena_messages m ON m.id = 11 SET t.posts = 2, t.last_post_id = 11, t.last_post_userid = 798, t.last_post_guest_name = \'\', t.last_post_time = m.time WHERE t.id = 9');
    cy.kunena_fixCategoryCounters();
  });

  it('has no tab for it, and does not save a post without a public text', () => {
    cy.request(`${base}&view=topic&layout=reply&catid=3&id=9`).then((page) => {
      expect(page.body, 'the form of the reply').to.contain('name="message"');

      cy.request({
        method: 'POST',
        url: `${base}&view=topic&task=post`,
        form: true,
        body: { catid: 3, id: 9, parentid: 10, authorname: `Visitor ${stamp}`, email: '', subject, message: '', message_private: 'The secret text.', [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: '1' },
        failOnStatusCode: false,
        followRedirect: false,
      });
      cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE subject = '${subject}'`).its('length').should('eq', 0);
      cy.then(() => expect(page.body, 'the tab of the private part').not.to.contain('data-bs-target="#message_private-tab"'));
    });
  });
});
