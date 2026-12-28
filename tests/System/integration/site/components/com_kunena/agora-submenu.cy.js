// Agora: the menu under an entry of the forum menu opened at the start of the bar, in the layout App on phones below the edge of the screen.
describe('Kunena Agora: the submenus of the forum menu', () => {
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
    // "Unread" becomes the child of "Recent Topics", the entry before it.
    cy.task('queryDB', "SELECT id, parent_id, level, lft, rgt FROM #__menu WHERE menutype = 'kunenamenu' AND level = 2 AND (link LIKE '%view=topics&mode=replies' OR link LIKE '%view=topics&layout=unread') ORDER BY lft").then((rows) => {
      expect(rows).to.have.length(2);
      old.items = rows;
      const [parent, child] = rows;
      const lft = Number(parent.lft);

      cy.task('queryDB', `UPDATE #__menu SET rgt = ${lft + 3} WHERE id = ${parent.id}`);
      cy.task('queryDB', `UPDATE #__menu SET parent_id = ${parent.id}, level = 3, lft = ${lft + 1}, rgt = ${lft + 2} WHERE id = ${child.id}`);
    });
  });

  after(() => {
    cy.then(() => (old.items ?? []).forEach((row) => {
      cy.task('queryDB', `UPDATE #__menu SET parent_id = ${row.parent_id}, level = ${row.level}, lft = ${row.lft}, rgt = ${row.rgt} WHERE id = ${row.id}`);
    }));
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('template', old.template);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
  });

  // The browser gives up the animation between two pages when the next one is opened at once.
  beforeEach(() => {
    cy.on('uncaught:exception', (error) => !/Transition was/.test(error.message));
  });

  it('opens a submenu under its entry', () => {
    layoutSet('');
    cy.viewport(1280, 800);
    // "Unread" is for members.
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=category&layout=list');
    cy.get('.agora-navbar .nav-item.parent:visible').first().then(($item) => {
      cy.wrap($item).children('a, button').first().click();
      cy.wrap($item).children('.kmenu-sub').should('be.visible').then(($menu) => {
        expect($menu[0].getBoundingClientRect().left, 'the start of the menu').to.be.closeTo($item[0].getBoundingClientRect().left, 3);
      });
    });
    cy.screenshot('agora-submenu', { capture: 'viewport' });
  });

  it('opens a submenu of the layout App above the bar on a phone', () => {
    layoutSet('app');
    cy.viewport(375, 740);
    // "Unread" is for members.
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=category&layout=list');
    cy.get('.agora-tonal-tabs .nav-item.parent').first().then(($item) => {
      // Force: the debug bar of the test site is over the bar.
      cy.wrap($item).children('a, button').first().click({ force: true });
      cy.wrap($item).children('.kmenu-sub').should('be.visible').then(($menu) => {
        const menu = $menu[0].getBoundingClientRect();
        const bar = Cypress.$('.agora-tonal-tabs')[0].getBoundingClientRect();

        expect(menu.top, 'the top of the menu').to.be.at.least(0);
        expect(menu.bottom, 'the menu ends above the bar').to.be.at.most(bar.top + 1);
      });
    });
    cy.screenshot('agora-app-submenu', { capture: 'viewport' });
  });
});
