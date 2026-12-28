// The page behind the menu item "Forum" (its default page) has the options of its own menu item. Joomla kept those of the item "Forum" for the whole
// request: a custom page was empty there. A custom page in the format "Text" keeps its lines.
describe('Kunena menu: the options of the default page of the forum', () => {
  let home;
  let custom;
  const set = (id, column, value) => cy.task('queryDB', `UPDATE #__menu SET ${column} = '${value.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE id = ${id}`);
  // Joomla keeps the menu in a cache.
  const clearCaches = () => {
    cy.task('deleteRelativePath', 'cache/_system');
    cy.task('deleteRelativePath', 'administrator/cache/_system');
  };

  beforeEach(() => {
    cy.task('queryDB', "SELECT id, link FROM #__menu WHERE client_id = 0 AND link LIKE '%option=com_kunena&view=home%' ORDER BY id ASC LIMIT 1").then((rows) => {
      [home] = rows;
    });
    cy.task('queryDB', "SELECT id, params FROM #__menu WHERE client_id = 0 AND published = 1 AND link = 'index.php?option=com_kunena&view=misc' ORDER BY id ASC LIMIT 1").then((rows) => {
      [custom] = rows;
      set(custom.id, 'params', JSON.stringify({ ...JSON.parse(custom.params || '{}'), body: 'Cypress first line\nCypress second line', body_format: 'text' }));
      set(home.id, 'link', home.link.replace(/&defaultmenu=\d+/, `&defaultmenu=${custom.id}`));
    });
    clearCaches();
  });

  afterEach(() => {
    cy.then(() => {
      set(custom.id, 'params', custom.params);
      set(home.id, 'link', home.link);
    });
    clearCaches();
  });

  it('shows the text of a custom page, with its lines', () => {
    cy.then(() => cy.request(`/index.php?option=com_kunena&view=home&Itemid=${home.id}`)).its('body')
      .should('match', /Cypress first line<br \/>\s*Cypress second line/);
  });
});
