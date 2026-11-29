// With the private messages off in the configuration, a post gets no private part: only the tab of the editor was hidden, and a
// post with the field message_private (the hidden field of the editor, a request by hand) got its private part all the same.
describe('Kunena private part: off in the configuration', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const subject = `Cypress private off ${stamp}`;
  const old = {};

  before(() => {
    cy.kunena_setOption('privateMessage', '0').then((value) => {
      old.privateMessage = value;
    });
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.floodProtection = value;
    });
  });

  after(() => {
    cy.kunena_setOption('privateMessage', old.privateMessage);
    cy.kunena_setOption('floodProtection', old.floodProtection);
    cy.task('queryDB', `SELECT id, thread FROM #__kunena_messages WHERE subject = '${subject}'`).then((rows) => {
      rows.forEach((row) => {
        cy.task('queryDB', `DELETE p, u, a FROM #__kunena_private_post_map pm JOIN #__kunena_private p ON p.id = pm.private_id LEFT JOIN #__kunena_private_user_map u ON u.private_id = p.id LEFT JOIN #__kunena_private_attachment_map a ON a.private_id = p.id WHERE pm.message_id = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_private_post_map WHERE message_id = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${row.thread}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${row.thread}`);
      });
    });
    // The counts of the user and of the category without the post.
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  it('saves the post without its private part', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({
        method: 'POST',
        url: `${base}&view=topic&task=post`,
        form: true,
        body: { catid: 3, subject, message: 'The public text.', message_private: 'The secret text.', [token]: '1' },
        failOnStatusCode: false,
        followRedirect: false,
      });
    });

    cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE subject = '${subject}'`).then((rows) => {
      expect(rows, 'the post').to.have.length(1);
      cy.task('queryDB', `SELECT private_id FROM #__kunena_private_post_map WHERE message_id = ${rows[0].id}`).its('length').should('eq', 0);
    });
  });
});
