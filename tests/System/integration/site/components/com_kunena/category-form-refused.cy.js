// The form of a category on the site, when its save is refused (no name): it went to the page of the category, or to an empty form, and
// everything which was typed was lost.
describe('Kunena categories: the category form on the site after a refused save', () => {
  const base = '/index.php?option=com_kunena&view=category';
  const stamp = Date.now();
  const text = `cypress-refused typed ${stamp}`;
  let id = 0;

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, params, iconset) VALUES (1, 'cypress-refused ${stamp}', 'cypress-refused-${stamp}', '', '', 'stored', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, '{}', 'default')`,
    ).then((category) => {
      id = category.insertId;
      cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-refused-${stamp}', 'catid', ${id}, 0)`);
    });
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias LIKE 'cypress-refused%${stamp}%'`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE category_id = ${id}`);
    cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE name LIKE 'cypress-refused%${stamp}%'`);
  });

  const refuse = () => {
    cy.get('#kcatm-name').clear();
    cy.get('textarea[name="description"]').clear({ force: true }).type(text, { force: true });
    cy.get('#kcatm-name').closest('form').find('input[type="submit"]').click();
    cy.get('textarea[name="description"]').should('have.value', text);
    cy.get('#kcatm-name').should('have.value', '');
  };

  it('keeps what was typed for an existing category, once', () => {
    cy.visit(`${base}&layout=manage&catid=${id}`);
    refuse();
    cy.get('#kcatm-name').closest('form').find('input[name="catid"]').should('have.value', String(id));

    cy.visit(`${base}&layout=manage&catid=${id}`);
    cy.get('textarea[name="description"]').should('have.value', 'stored');
  });

  it('keeps what was typed for a new category', () => {
    cy.visit(`${base}&layout=create&parentid=1`);
    refuse();
    cy.get('#kcatm-name').closest('form').find('input[name="catid"]').should('have.value', '0');
    cy.get('#parentid').should('have.value', '1');
  });

  it('makes one category with a double click on Save', () => {
    cy.visit(`${base}&layout=create&parentid=1`);
    cy.get('#kcatm-name').type(`cypress-refused twice ${stamp}`);
    cy.get('#kcatm-name').closest('form').then(($form) => {
      // The second submit before the first one leaves the page.
      const sent = [];
      $form[0].addEventListener('submit', (event) => sent.push(event.defaultPrevented));
      const save = $form.find('input[type="submit"]')[0];
      save.click();
      save.click();
      expect(sent).to.deep.eq([false, true]);
    });
    cy.get('#kcatm-name').should('not.exist');
    cy.task('queryDB', `SELECT id FROM #__kunena_categories WHERE name = 'cypress-refused twice ${stamp}'`).should('have.length', 1);
  });
});
