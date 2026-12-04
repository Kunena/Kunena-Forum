// The lists of posts (view=topics&layout=posts) under a menu item with a "Browser Page Title": the title of the page was empty
// (only " - <board>"): the page checked page_title, then read the parameter menu-title, which no menu item has.
describe('Kunena lists of posts: the browser page title of the menu item', () => {
  const stamp = Date.now();
  const title = `Cypress posts title ${stamp}`;
  let item;
  const old = {};

  before(() => {
    // The menu item of the recent topics of the site.
    cy.task('queryDB', "SELECT id, params FROM #__menu WHERE client_id = 0 AND published = 1 AND link LIKE '%option=com_kunena&view=topics&mode=replies%' ORDER BY id LIMIT 1").then((rows) => {
      item = rows[0].id;
      old.params = rows[0].params;

      const params = JSON.parse(old.params || '{}');

      params.page_title = title;

      return cy.task('queryDB', `UPDATE #__menu SET params = '${JSON.stringify(params)}' WHERE id = ${item}`);
    });
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__menu SET params = '${old.params}' WHERE id = ${item}`));
  });

  it('has the page title of the menu item', () => {
    cy.request(`/index.php?option=com_kunena&view=topics&layout=posts&mode=recent&userid=798&Itemid=${item}`).then((page) => {
      const found = /<title>([^<]*)<\/title>/.exec(String(page.body));

      expect(found && found[1], 'the title of the page').to.include(title);
    });
  });
});
