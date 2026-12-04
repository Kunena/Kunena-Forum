// The period of a list of topics (sel, in hours) is kept in the session of the visitor. A number which is too large for a date was an
// error page, and as it was kept, every list of topics was one for a member from then on, until he logged out.
describe('Kunena topic lists: a period which is too large for a date', () => {
  const list = (query) => cy.request({ url: `/index.php?option=com_kunena&view=topics&layout=default&mode=topics${query}`, failOnStatusCode: false }).its('status');

  it('lists the topics, and the list still works after it', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    list('&sel=99999999999999999999').should('eq', 200);
    list('').should('eq', 200);
    list('&sel=720').should('eq', 200);
  });
});
