// A page of the forum without an Itemid is sent to the address with the menu item of the forum which the visitor may see. When
// that menu item cannot carry the page (here: the home and the index of the forum are for the registered users, a guest sees only
// the lists), the address stayed the same, and the redirect went to it again until the browser gave up.
describe('Kunena addresses without an Itemid: no endless redirect', () => {
  const items = [251, 252];
  let access;

  before(() => {
    cy.task('queryDB', `SELECT id, access FROM #__menu WHERE id IN (${items.join(',')})`).then((rows) => {
      access = rows;
    });
    cy.task('queryDB', `UPDATE #__menu SET access = 2 WHERE id IN (${items.join(',')})`);
  });

  after(() => {
    cy.then(() => access.forEach((row) => cy.task('queryDB', `UPDATE #__menu SET access = ${Number(row.access)} WHERE id = ${Number(row.id)}`)));
  });

  it('shows the topic', () => {
    cy.request({ url: '/index.php?option=com_kunena&view=topic&catid=3&id=1', failOnStatusCode: false, followRedirect: false }).then((response) => {
      if (response.status >= 300 && response.status < 400) {
        // One redirect at most, to another address.
        expect(response.redirectedToUrl, 'the address of the redirect').not.to.eq(response.allRequestResponses?.[0]?.['Request URL']);
        cy.request({ url: response.redirectedToUrl, failOnStatusCode: false, followRedirect: false }).its('status').should('eq', 200);
      } else {
        expect(response.status).to.eq(200);
      }
    });
  });
});
