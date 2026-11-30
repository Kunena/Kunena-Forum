// "Save as Copy" of the edit form of a category checks the category in, as "Save" and "Close" do: the copy was saved and checked
// in, and the category which was edited stayed checked out by the admin (the other admins could not save, publish or order it).
describe('Kunena backend category: save as copy', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const stamp = Date.now();
  const name = `Cypress copy ${stamp}`;
  const ids = {};
  const checkedOut = () => cy.task('queryDB', `SELECT checked_out FROM #__kunena_categories WHERE id = ${ids.category}`).then((rows) => Number(rows[0].checked_out || 0));

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, '${name}', 'cypress-copy-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, '{}', 'default')`,
    ).then((category) => {
      ids.category = category.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-copy-${stamp}', 'catid', ${category.insertId}, 0)`);
    });
  });

  // The category and its copy ("Cypress copy <stamp> (2)", whose alias has the next number) are removed with their aliases.
  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE type = 'catid' AND item IN (SELECT id FROM #__kunena_categories WHERE name LIKE '${name}%')`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE name LIKE '${name}%'`);
  });

  it('checks in the category which was edited', () => {
    cy.doAdministratorLogin();
    cy.visit(`${admin}&view=category&layout=edit&catid=${ids.category}`);

    // The edit form checks the category out.
    cy.then(() => checkedOut()).should('be.greaterThan', 0);

    cy.get('joomla-toolbar-button button.button-save-copy').click();
    cy.location('search').should('not.contain', 'layout=edit');
    cy.get('#system-message-container').should('contain', `${name} (2)`);

    cy.task('queryDB', `SELECT COUNT(*) AS n FROM #__kunena_categories WHERE name LIKE '${name}%'`).then((rows) => {
      expect(Number(rows[0].n), 'the copy is saved').to.eq(2);
    });
    cy.then(() => checkedOut()).should('eq', 0);
  });
});
