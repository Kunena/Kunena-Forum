// A rank or an emoticon whose save is refused: the form is opened again with what was typed (it went to the list, and everything had to
// be typed again). Nothing is saved: the values are refused by the server.
describe('Kunena ranks and emoticons: the form of a refused save', () => {
  const base = '/administrator/index.php?option=com_kunena';

  beforeEach(() => {
    cy.doAdministratorLogin();
  });

  it('keeps the values of a new rank, once', () => {
    cy.visit(`${base}&view=rank&layout=add`);
    cy.get('#krank-title').type('Cypress "refused"');
    cy.get('#krank-min').clear().type('1.000"x');
    cy.get('#krank-special').check();
    cy.get('#krank-group').select('8');
    cy.get('#rankImage option').eq(1).invoke('val').then((image) => {
      cy.get('#rankImage').select(image);
      cy.get('#adminForm').submit();

      cy.location('search').should('contain', 'view=rank&');
      cy.get('#system-message-container').should('contain.text', 'Invalid field');
      cy.get('#krank-title').should('have.value', 'Cypress "refused"');
      cy.get('#krank-min').should('have.value', '1.000"x');
      cy.get('#krank-special').should('be.checked');
      cy.get('#krank-group').should('have.value', '8');
      cy.get('#rankImage').should('have.value', image);
    });

    cy.reload();
    cy.get('#krank-title').should('have.value', '');
    cy.get('#krank-min').should('have.value', '1');
  });

  it('keeps the values of a new emoticon', () => {
    cy.visit(`${base}&view=smiley&layout=add`);
    // The field has a maximum length, which a script or another browser passes.
    cy.get('#ksmiley-code').invoke('removeAttr', 'maxlength').type(':cypress-too-long:');
    cy.get('#ksmiley-bar').check();
    cy.get('#smiley_url option').eq(1).invoke('val').then((image) => {
      cy.get('#smiley_url').select(image);
      cy.get('#adminForm').submit();

      cy.location('search').should('contain', 'view=smiley&');
      cy.get('#ksmiley-code').should('have.value', ':cypress-too-long:');
      cy.get('#ksmiley-bar').should('be.checked');
      cy.get('#smiley_url').should('have.value', image);
    });
  });
});
