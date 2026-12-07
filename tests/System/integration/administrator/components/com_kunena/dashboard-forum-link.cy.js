describe('Dashboard forum link', () => {
  it('opens the published forum home menu item', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=cpanel');

    cy.get('.kd-hero__actions a.kd-btn--ghost').invoke('attr', 'href').then((href) => {
      const url = new URL(href, Cypress.config('baseUrl'));
      const id = Number(url.searchParams.get('Itemid'));

      expect(id).to.be.greaterThan(0);
      cy.task('queryDB', `SELECT id FROM #__menu WHERE id = ${id} AND client_id = 0 AND published = 1 AND link LIKE 'index.php?option=com_kunena&view=home%'`)
        .then((rows) => expect(rows).to.have.length(1));
      cy.request(href).its('status').should('eq', 200);
    });
  });
});
