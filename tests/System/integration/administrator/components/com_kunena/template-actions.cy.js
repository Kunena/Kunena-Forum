describe('Kunena templates: list actions', () => {
  beforeEach(() => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=templates');
  });

  it('loads the actions script and handles row selection and the default-template action', () => {
    const scriptPath = new URL('media/kunena/core/js/actions.js', Cypress.config('baseUrl')).pathname;

    cy.get('script[src]').should(($scripts) => {
      const paths = [...$scripts].map((script) => new URL(script.src).pathname);
      expect(paths).to.include(scriptPath);
    });

    cy.get('#adminForm input[data-kunena-checked]').first().check();
    cy.get('#adminForm input[name="boxchecked"]').should('have.value', '1');

    cy.window().then((win) => {
      cy.stub(win.Joomla, 'listItemTask').as('listItemTask');
    });
    cy.get('#adminForm [data-kunena-item-task="template.publish"]').first().then(($link) => {
      const item = $link.attr('data-kunena-item');
      cy.wrap($link).click();
      cy.get('@listItemTask').should('have.been.calledOnceWith', item, 'template.publish');
    });
  });
});
