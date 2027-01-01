// A double click on "Save" in a form of the backend which makes something new made two of them: Joomla's toolbar sends the form at every click
// (assets/js/submitonce.js of the template Aurelia ignores the second one). The categories and the emoticons use the same script.
describe('Kunena backend: a new item is saved once', () => {
  const title = `Cypress once ${Date.now()}`;

  afterEach(() => cy.task('queryDB', `DELETE FROM #__kunena_ranks WHERE rankTitle = '${title}'`));

  it('makes one rank with a double click on Save', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=rank&layout=add');
    cy.get('#adminForm input[name="rankTitle"]').type(title);
    cy.get('#adminForm').then(($form) => {
      const sent = [];
      $form[0].addEventListener('submit', (event) => sent.push(event.defaultPrevented));
      cy.get('#toolbar .button-save, #toolbar-save button').first().then(($button) => {
        $button[0].click();
        $button[0].click();
        expect(sent).to.deep.eq([false, true]);
      });
    });
    cy.contains('#adminForm', title).should('exist');
    cy.task('queryDB', `SELECT rankId FROM #__kunena_ranks WHERE rankTitle = '${title}'`).should('have.length', 1);
  });
});
