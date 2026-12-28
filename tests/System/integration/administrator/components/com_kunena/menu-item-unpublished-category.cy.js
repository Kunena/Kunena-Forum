// The form of a menu item keeps a chosen category which is not published at the moment: it had no option, so the browser did not send it, and the next save of
// the menu item lost it (a list which hides that category showed it again once it was published).
describe('Kunena menu item: a chosen category which is not published', () => {
  const stamp = Date.now();
  let item;
  let category;

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'Cypress closed ${stamp}', 'cypress-closed-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 0, '{}', 'default')`,
    ).then((row) => {
      category = row.insertId;
    });
    cy.task('queryDB', "SELECT id, params FROM #__menu WHERE client_id = 0 AND link = 'index.php?option=com_kunena&view=topics&mode=noreplies' ORDER BY id LIMIT 1").then((rows) => {
      [item] = rows;
      const params = JSON.stringify({ ...JSON.parse(item.params), topics_catselection: '2', topics_categories: [String(category)] });
      cy.task('queryDB', `UPDATE #__menu SET params = '${params.replace(/\\/g, '\\\\').replace(/'/g, "''")}' WHERE id = ${item.id}`);
    });
  });

  afterEach(() => {
    // Opening the form checks the menu item out.
    cy.then(() => cy.task('queryDB', `UPDATE #__menu SET params = '${item.params.replace(/\\/g, '\\\\').replace(/'/g, "''")}', checked_out = NULL, checked_out_time = NULL WHERE id = ${item.id}`));
  });

  it('is chosen in the form', () => {
    cy.doAdministratorLogin();
    cy.then(() => cy.visit(`/administrator/index.php?option=com_menus&task=item.edit&id=${item.id}`));
    cy.get('select[name="jform[params][topics_categories][]"]').then((select) => {
      expect([...select[0].selectedOptions].map((option) => option.value)).to.deep.equal([String(category)]);
      expect(select[0].selectedOptions[0].text).to.contain(`Cypress closed ${stamp}`);
      expect(select[0].options.length).to.be.greaterThan(2);
    });
  });
});
