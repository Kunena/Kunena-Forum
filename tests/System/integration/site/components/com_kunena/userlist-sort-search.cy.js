// The sort of the user list (the column headers, the sort buttons of Agora) sends the form of the list: the search of the list was
// not in it, and a sorted search result was the whole list again.
describe('Kunena user list: a sorted search result', () => {
  const base = '/index.php?option=com_kunena';

  it('keeps the search when the list is sorted', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.visit(`${base}&view=user&layout=list&search=ci-adm`);
    cy.get('#kuserlist-form input[name="search"]').should('have.value', 'ci-adm');
    // The sort sends the form (as kunenatableOrdering() of the template): the list is still the search result.
    cy.get('#kuserlist-form').then((form) => {
      form.find('input[name="filter_order"]').val('posts');
      form.find('input[name="filter_order_Dir"]').val('desc');
      form[0].submit();
    });
    cy.get('#kuserlist-form').should('exist');
    cy.get('body').should('not.contain', 'ci-user-17082005').and('not.contain.text', 'CI Second');
    cy.get('#kuserlist-form input[name="search"]').should('have.value', 'ci-adm');
  });
});
