// The user list sorts the names only by a column which has them: with the display names the list showed the display names and
// sorted them by the usernames which the forum hides, which gave away their order.
describe('Kunena user list: the sort by a hidden name', () => {
  const base = '/index.php?option=com_kunena';
  const old = {};

  before(() => {
    cy.kunena_setOption('username', '2').then((value) => {
      old.username = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('username', old.username);
  });

  it('offers no sort by the username', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=user&layout=list`).its('body').then((body) => {
      expect(body, 'the list').to.contain('kuserlist-form');
      expect(body, 'the sort by the username').not.to.contain("kunenatableOrdering('username'");
    });
    // An address with the order: the list is not sorted by the usernames (the order falls back to the id).
    cy.request(`${base}&view=user&layout=list&filter_order=username&filter_order_Dir=asc`).its('body').should('not.contain', "kunenatableOrdering('username'");
  });
});
