// A section whose categories are not listed on the index (its option "Show the categories" off) says how many categories it has:
// the count was 1 whatever their number, and a section without a category got the row instead of "no forums".
describe('Kunena index: the number of the categories of a section which are not listed', () => {
  const stamp = Date.now();
  const old = {};
  let added;

  beforeEach(() => {
    cy.task('queryDB', 'SELECT params FROM #__kunena_categories WHERE id = 1').then((rows) => {
      old.params = rows[0].params;
      const params = JSON.parse(rows[0].params || '{}');

      params.display = { index: { parent: '3', children: '1' } };
      cy.task('queryDB', `UPDATE #__kunena_categories SET params = '${JSON.stringify(params)}' WHERE id = 1`);
    });
    // A second category in the section 1.
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'Cypress hidden ${stamp}', 'cypress-hidden-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, '{}', 'default')`,
    ).then((result) => {
      added = result.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-hidden-${stamp}', 'catid', ${added}, 0)`);
    });
  });

  afterEach(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_categories SET params = '${String(old.params).replace(/'/g, "\\'")}' WHERE id = 1`));
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-hidden-${stamp}'`);
    cy.then(() => cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${added}`));
    // The index is kept in the cache of the forum.
    cy.task('deleteRelativePath', 'cache/com_kunena');
  });

  it('counts the two categories of the section', () => {
    cy.task('deleteRelativePath', 'cache/com_kunena');
    cy.request('/index.php?option=com_kunena&view=category&layout=list').its('body').should('include', '2 hidden');
  });
});
