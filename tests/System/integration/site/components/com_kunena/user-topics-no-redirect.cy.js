// "SEF Redirect" = No: an address without a menu item is shown as it is. The lists of the topics of a user went to their menu item all the same.
describe('Kunena lists of the topics of a user: without "SEF Redirect"', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};

  before(() => {
    cy.kunena_setOption('sefRedirect', '0').then((value) => {
      old.sefRedirect = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('sefRedirect', old.sefRedirect);
  });

  it('are shown at the address which was asked for', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    ['&view=topics&mode=replies', '&view=topics&layout=user&mode=posted', '&view=topics&layout=user&mode=started'].forEach((address) => {
      // Joomla makes a short address of it; that is the last one, not the one of a menu item.
      cy.request(`${base}${address}`).then((page) => expect(page.redirects?.at(-1), address).to.contain('/component/kunena/'));
    });
  });
});
