// The layout set Cards of Agora shows the lists of topics as cards and hides the head of the table: the box "check all" of a
// moderator is in that head (the cards have a box each), so a moderator ticked every card one by one. The box stays now.
describe('Kunena Agora cards: the box "check all"', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;

      return cy.writeFile(params(), /^layoutSet=.*$/m.test(text) ? text.replace(/^layoutSet=.*$/m, 'layoutSet="cards"') : `${text.trimEnd()}\nlayoutSet="cards"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  it('shows the box and ticks every card with it', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=category&catid=3');

    cy.get('.agora-row-card').should('exist');
    cy.get('input.kcheckall').should('be.visible').check();
    cy.get('.agora-row-card input[type="checkbox"][name^="topics"]').each(($box) => {
      expect($box, 'the box of the card').to.be.checked;
    });
    cy.screenshot('agora-cards-check-all', { capture: 'viewport' });
  });

  // The target of the arrow was in the head of the table, which the cards and a phone do not show: nothing happened.
  it('goes to the top of the list with the arrow in its foot', () => {
    cy.visit('/index.php?option=com_kunena&view=category&catid=3');
    cy.scrollTo('bottom', { ensureScrollable: false });
    cy.get('a[href^="#forumtop"]').should('have.length', 1).then(($arrow) => {
      const target = $arrow.attr('href').slice(1);

      cy.get(`[id="${target}"]`).should('have.length', 1).then(($target) => {
        expect($target[0].getClientRects().length, 'the target has a place on the page').to.be.greaterThan(0);
      });
    });
    cy.get('a[href^="#forumtop"]').click();
    cy.location('hash').should('match', /^#forumtop/);
    cy.get('[id^="forumtop"]').then(($target) => {
      expect($target[0].getBoundingClientRect().top, 'the top of the list is in the window').to.be.within(-5, Cypress.config('viewportHeight'));
    });
  });
});
