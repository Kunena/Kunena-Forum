// Agora on phones: the box "check all" of a moderator was hidden (the head of the table was), so every topic was ticked one by one, and the
// actions in the foot were wider than the list, which moved sideways.
describe('Kunena Agora: the lists of a moderator on phones', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  const layoutSet = (name) => cy.then(() => cy.writeFile(params(), /^layoutSet=.*$/m.test(old.params) ? old.params.replace(/^layoutSet=.*$/m, `layoutSet="${name}"`) : `${old.params.trimEnd()}\nlayoutSet="${name}"\n`))
    .then(() => cy.task('deleteRelativePath', 'cache/com_kunena_template'));

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  // The browser gives up the animation between two pages when the next one is opened at once.
  beforeEach(() => {
    cy.on('uncaught:exception', (error) => !/Transition was/.test(error.message));
  });

  it('ticks all the topics of a category on a phone', () => {
    layoutSet('');
    cy.viewport(375, 740);
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=category&catid=3');
    cy.get('input.kcheckall').should('be.visible').check();
    cy.get('input[type="checkbox"][name^="topics"]').should('have.length.greaterThan', 0).each(($box) => {
      expect($box, 'the box of the topic').to.be.checked;
    });
    cy.get('input.kcheckall').closest('table').then(($table) => {
      expect($table[0].scrollWidth, 'the list does not move sideways').to.be.at.most($table[0].clientWidth);
    });
    cy.get('button[name="kcheckgo"]').should('be.visible');
    cy.screenshot('agora-phone-check-all', { capture: 'viewport' });
  });
});
