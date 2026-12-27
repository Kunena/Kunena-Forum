// The layout "App" of Agora has no tab bar on phones and tablets, but got its rules: the login of the top bar was hidden (a guest had no way
// to sign in), and the button of a member was over the last tabs of App.
describe('Kunena Agora layout App: the login on small screens', () => {
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const old = {};

  before(() => {
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;

      return cy.writeFile(params(), /^layoutSet=.*$/m.test(text) ? text.replace(/^layoutSet=.*$/m, 'layoutSet="app"') : `${text.trimEnd()}\nlayoutSet="app"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  [[375, 800], [800, 1000]].forEach(([width, height]) => {
    it(`shows a guest the login at ${width} pixels`, () => {
      cy.viewport(width, height);
      cy.visit('/index.php?option=com_kunena&view=category&layout=list');
      cy.get('.agora-tonal-nav #klogin-mobile').should('be.visible').click();
      cy.get('.agora-tonal-nav .agora-navbar-end .dropdown-menu.show').should('be.visible').then(($menu) => {
        const box = $menu[0].getBoundingClientRect();

        expect(box.left, 'the start of the menu').to.be.at.least(0);
        expect(box.right, 'the end of the menu').to.be.at.most(width);
      });
    });

    it(`keeps the button of a member off the tabs at ${width} pixels`, () => {
      cy.viewport(width, height);
      cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
      cy.visit('/index.php?option=com_kunena&view=category&layout=list');
      cy.get('.agora-tonal-nav .klogout .dropdown-toggle').should('be.visible').then(($button) => {
        const button = $button[0].getBoundingClientRect();
        const tabs = Cypress.$('.agora-tonal-tabs')[0].getBoundingClientRect();
        const apart = button.bottom <= tabs.top || button.top >= tabs.bottom || button.right <= tabs.left || button.left >= tabs.right;

        expect(apart, 'the button and the tabs do not overlap').to.equal(true);
        expect(button.top, 'the button is in the top bar').to.be.lessThan(height / 2);
      });
    });
  });
});
