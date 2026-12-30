// The logout of the profile menu sent the user back to the page of the forum where he was. In a forum for members only that is a page which
// he may no longer see. The option "Page after logout" of the plugin Kunena - Joomla is a menu item; without one all stays as it was.
// The options of the plugin are put back.
describe('Kunena: the page after a logout', () => {
  const user = { name: 'ci-user', password: 'ci-user-17082005-x' };
  const forum = '/index.php?option=com_kunena&view=category&catid=3';
  const where = "type = 'plugin' AND folder = 'kunena' AND element = 'joomla'";
  const escape = (text) => text.replaceAll('\\', '\\\\').replaceAll("'", "\\'");
  const setPage = (id) => cy.task('queryDB', `UPDATE #__extensions SET params = JSON_SET(IF(params = '', '{}', params), '$.logout', '${id}') WHERE ${where}`);
  let original;
  let item;

  const logout = () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(forum);
    cy.get('#logout-form').first().then((form) => form[0].querySelector('button[type="submit"]').click());
    cy.get('#logout-form').should('not.exist');
  };

  before(() => {
    cy.task('queryDB', `SELECT params FROM #__extensions WHERE ${where}`).then((rows) => {
      original = rows[0].params;
    });
    cy.task(
      'queryDB',
      "SELECT id, alias, home FROM #__menu WHERE client_id = 0 AND published = 1 AND type = 'component' AND access = 1 AND link NOT LIKE '%com_kunena%' ORDER BY home DESC, id LIMIT 1",
    ).then((rows) => {
      expect(rows, 'a menu item which is not of the forum').to.have.length(1);
      [item] = rows;
    });
  });

  after(() => {
    if (original !== undefined) {
      cy.task('queryDB', `UPDATE #__extensions SET params = '${escape(original)}' WHERE ${where}`);
    }
  });

  it('stays on the page of the forum without a menu item', () => {
    setPage('');
    logout();
    cy.location('href').should('match', /catid=3|\/forum|com_kunena|main/);
    cy.get('#kunena').should('exist');
  });

  it('is the menu item of the option', () => {
    setPage(item.id);
    logout();
    cy.get('#kunena').should('not.exist');
    cy.location('pathname').should('match', item.home ? /\/(index\.php\/?)?(tests\/?)?(index\.php\/?)?$/ : new RegExp(item.alias));
  });

  it('is an option of the plugin', () => {
    cy.task('queryDB', `SELECT extension_id FROM #__extensions WHERE ${where}`).then((rows) => {
      cy.doAdministratorLogin(Cypress.expose('username'), Cypress.expose('password'), false);
      cy.visit(`/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=${rows[0].extension_id}`);
      cy.get('[name="jform[params][logout]"]').should('exist');
      cy.get('label[for^="jform_params_logout"]').invoke('text').should('not.contain', 'PLG_KUNENA');
      cy.contains('button, a', /cancel|close|annuleren|sluiten/i).first().click();
    });
  });
});
