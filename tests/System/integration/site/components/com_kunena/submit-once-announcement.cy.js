// A double click on "Save" of a new announcement made two of them (assets/js/submitonce.js ignores the second one).
describe('Kunena announcements: a new announcement is saved once', () => {
  const title = `Cypress once ${Date.now()}`;

  afterEach(() => cy.task('queryDB', `DELETE FROM #__kunena_announcement WHERE title = '${title}'`));

  it('makes one announcement with a double click on Save', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.visit('/index.php?option=com_kunena&view=announcement&layout=create');
    cy.get('#ann-title').type(title);
    cy.get('#ann-short').type('Short', { force: true });
    cy.get('#editform').then(($form) => {
      const sent = [];
      $form[0].addEventListener('submit', (event) => sent.push(event.defaultPrevented));
      const save = $form.find('[type="submit"]')[0];
      save.click();
      save.click();
      expect(sent).to.deep.eq([false, true]);
    });
    cy.get('#editform').should('not.exist');
    cy.task('queryDB', `SELECT id FROM #__kunena_announcement WHERE title = '${title}'`).should('have.length', 1);
  });
});
