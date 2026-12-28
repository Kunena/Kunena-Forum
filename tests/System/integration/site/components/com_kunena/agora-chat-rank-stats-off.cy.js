// The layout set Chat of Agora shows the rank beside the name of the author: with "Show User Statistics" off (the rank is a statistic
// of the user) the profile box of Aurelia leaves it out, the chat bubble showed it.
describe('Kunena Agora chat: the rank with the user statistics off', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.kunena_setOption('showUserStats', '0').then((value) => {
      old.stats = value ?? null;
    });
    cy.kunena_setOption('showKarma', '0').then((value) => {
      old.karma = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;

      return cy.writeFile(params(), /^layoutSet=.*$/m.test(text) ? text.replace(/^layoutSet=.*$/m, 'layoutSet="chat"') : `${text.trimEnd()}\nlayoutSet="chat"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.kunena_setOption('showKarma', old.karma);
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('showUserStats', old.stats);
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  it('shows no rank in the bubbles', () => {
    cy.request('/index.php?option=com_kunena&view=topic&catid=3&id=9').its('body').then((body) => {
      expect(body, 'the chat bubbles').to.contain('agora-chat-bubble');
      expect(body, 'a rank').not.to.contain('agora-chat-rank');
    });
  });

  // The buttons were nowhere in this layout: nobody could give karma.
  it('gives a member the buttons of the karma with the statistics on', () => {
    cy.kunena_setOption('showUserStats', '1');
    cy.kunena_setOption('showKarma', '1');
    // The posts of the topic are of ci-user, who gives himself none.
    cy.doFrontendLogin();
    cy.visit('/index.php?option=com_kunena&view=topic&catid=3&id=9');
    cy.get('.agora-chat-bubble .agora-chat-rank a[href*="karmaup"]').should('exist');
    cy.get('.agora-chat-bubble .agora-chat-rank a[href*="karmadown"]').should('exist');
  });
});
