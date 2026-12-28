// The box "post as anonymous" of the form of a new topic follows the category which is chosen: shown in a category which allows
// anonymous messages, and checked only where the category makes them anonymous by default (postAnonymous). A category which only
// allows them checked the box too, so the user who changed the category posted anonymously without asking for it. Nothing is
// posted; the categories of the test are removed after it.
describe('Kunena anonymous: the box of a new topic when the category is changed', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const user = { name: 'ci-user', password: 'ci-user-17082005-x' };
  const ids = {};

  // The categories of the test are children of the first one: the form of a category without children has no list of categories.
  const category = (key, parentid, allowAnonymous, postAnonymous, params = '{}') => cy.task(
    'queryDB',
    `INSERT INTO #__kunena_categories (parentid, name, alias, icon, class_sfx, description, headerdesc, topictemplate, accesstype, access, pubAccess, pubRecurse, adminAccess, adminRecurse, ordering, published, allowAnonymous, postAnonymous, params, iconset) VALUES (${parentid}, 'Cypress anon ${key} ${stamp}', 'cypress-anon-${key}-${stamp}', '', '', '', '', '', 'joomla.level', 1, 1, 1, 8, 1, 99, 1, ${allowAnonymous}, ${postAnonymous}, '${params}', 'default')`,
  ).then((result) => {
    ids[key] = result.insertId;
    cy.task('queryDB', `INSERT INTO #__kunena_aliases (alias, type, item, state) VALUES ('cypress-anon-${key}-${stamp}', 'catid', ${result.insertId}, 0)`);
  });

  beforeEach(() => {
    category('first', 1, 1, 0).then(() => {
      category('allows', ids.first, 1, 0);
      category('default', ids.first, 1, 1);
      category('none', ids.first, 0, 0);
      // The users see only their own topics: no anonymous post there, although it is allowed (and the default).
      category('helpdesk', ids.first, 1, 1, '{"ownTopicsOnly":1}');
    });
  });

  afterEach(() => {
    ['helpdesk', 'none', 'default', 'allows', 'first'].forEach((key) => {
      cy.task('queryDB', `DELETE FROM #__kunena_aliases WHERE alias = 'cypress-anon-${key}-${stamp}'`);
      cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE category_id = ${ids[key]}`);
      cy.task('queryDB', `DELETE FROM #__kunena_categories WHERE id = ${ids[key]}`);
    });
  });

  it('checks the box only in a category which makes the messages anonymous by default', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(`${base}&view=topic&layout=create&catid=${ids.first}`);
    cy.get('#kanonymous').should('not.be.checked');

    cy.get('#postcatid').then(($select) => {
      $select.val(String(ids.allows));
      $select[0].dispatchEvent(new Event('change', { bubbles: true }));
    });
    cy.get('#kanynomous-check').should('be.visible');
    cy.get('#kanonymous').should('not.be.checked');

    cy.get('#postcatid').then(($select) => {
      $select.val(String(ids.default));
      $select[0].dispatchEvent(new Event('change', { bubbles: true }));
    });
    cy.get('#kanonymous').should('be.checked');

    cy.get('#postcatid').then(($select) => {
      $select.val(String(ids.none));
      $select[0].dispatchEvent(new Event('change', { bubbles: true }));
    });
    cy.get('#kanynomous-check').should('not.be.visible');
    cy.get('#kanonymous').should('not.be.checked');

    ['default', 'helpdesk'].forEach((key) => {
      cy.get('#postcatid').then(($select) => {
        $select.val(String(ids[key]));
        $select[0].dispatchEvent(new Event('change', { bubbles: true }));
      });
      cy.get('#kanynomous-check').should(key === 'default' ? 'be.visible' : 'not.be.visible');
      cy.get('#kanonymous').should(key === 'default' ? 'be.checked' : 'not.be.checked');
    });
  });

  // The form had no box when it opened in a category without anonymous messages: no choice in the category which was chosen then.
  it('shows the box when the form opens in a category without it and another one is chosen', () => {
    cy.task('queryDB', `UPDATE #__kunena_categories SET allowAnonymous = 0 WHERE id = ${ids.first}`);
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(`${base}&view=topic&layout=create&catid=${ids.first}`);
    cy.get('#kanonymous-section').should('not.be.visible');
    cy.get('#kanonymous').should('not.be.checked');
    cy.get('#postcatid').then(($select) => {
      $select.val(String(ids.default));
      $select[0].dispatchEvent(new Event('change', { bubbles: true }));
    });
    cy.get('#kanonymous-section h2').should('be.visible');
    cy.get('#kanonymous').should('be.visible').and('be.checked');
  });

  // The box was the one of the category of the address: hidden and not ticked, so the topic was sent again with the name of the user.
  it('keeps the box ticked when the topic is refused', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(`${base}&view=topic&layout=create&catid=${ids.first}`);
    cy.task('queryDB', `UPDATE #__kunena_categories SET allowAnonymous = 0 WHERE id = ${ids.first}`);
    cy.reload();
    cy.get('#kanonymous-section').should('not.be.visible');
    cy.get('#postcatid').then(($select) => {
      $select.val(String(ids.allows));
      $select[0].dispatchEvent(new Event('change', { bubbles: true }));
    });
    cy.get('#kanonymous').check();
    cy.get('#subject').type(`Cypress refused ${stamp}`);
    // Without a text, and without the checks of the browser: the server refuses it.
    cy.get('#postform').then(($form) => {
      $form[0].dataset.sent = '1';
      HTMLFormElement.prototype.submit.call($form[0]);
    });
    cy.get('#postform:not([data-sent])').should('exist');
    cy.get('#subject').should('have.value', `Cypress refused ${stamp}`);
    cy.get('#postcatid').should('have.value', String(ids.allows));
    cy.get('#kanonymous').should('be.visible').and('be.checked');
  });
});
