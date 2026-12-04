// A page of the forum without an Itemid is sent to the address with the menu item of the forum which the visitor may see. When
// that menu item cannot carry the page (here: the home and the index of the forum are for the registered users, a guest sees only
// the lists), the address stayed the same, and the redirect went to it again until the browser gave up.
describe('Kunena addresses without an Itemid: no endless redirect', () => {
  let access = [];

  before(() => {
    cy.task('queryDB', "SELECT id, access FROM #__menu WHERE client_id = 0 AND (link LIKE '%option=com_kunena&view=home%' OR link LIKE '%option=com_kunena&view=category&layout=list%' OR link LIKE '%option=com_kunena&view=user')").then((rows) => {
      expect(rows.length, 'the menu items of the home and the index').to.be.greaterThan(0);
      access = rows;
      cy.task('queryDB', `UPDATE #__menu SET access = 2 WHERE id IN (${rows.map((row) => Number(row.id)).join(',')})`);
    });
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

  // The page of a category has the index of its subcategories in it, which sent the visitor to the index of the forum.
  it('shows the category', () => {
    cy.request({ url: '/index.php?option=com_kunena&view=category&catid=3', failOnStatusCode: false }).then((response) => {
      expect(response.status).to.eq(200);
      expect(/<title>([^<]*)/.exec(response.body)?.[1], 'the title of the page').to.contain('General Discussion');
    });
  });

  // The profile has lists of topics in its tabs: each one sent the visitor to its own address, from one tab to the next without an end.
  it('shows the own profile of a member', () => {
    cy.task('queryDB', "UPDATE #__menu SET access = 6 WHERE client_id = 0 AND (link LIKE '%option=com_kunena&view=home%' OR link LIKE '%option=com_kunena&view=user')");
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request({ url: '/index.php?option=com_kunena&view=user', failOnStatusCode: false }).then((response) => {
      expect(response.status).to.eq(200);
      expect((response.redirects ?? []).length, 'the redirects').to.be.lessThan(4);
    });
  });
});
