// "Apply" of the backend edit page of a user with a token which is not valid any more (the page was open too long) goes back to the
// form with the error, as "Save" goes back to the list: the page was empty (no form, no toolbar) and the edits were gone.
describe('Kunena backend user: apply without a valid token', () => {
  it('goes back to the form', () => {
    cy.doAdministratorLogin();
    cy.request({
      method: 'POST',
      url: '/administrator/index.php?option=com_kunena&task=user.applychanges',
      form: true,
      body: { uid: 99999999, signature: 'x' },
      followRedirect: false,
    }).then((response) => {
      expect(response.status).to.eq(303);
      expect(response.headers.location).to.contain('view=user').and.to.contain('layout=edit').and.to.contain('userid=99999999');
    });
  });
});
