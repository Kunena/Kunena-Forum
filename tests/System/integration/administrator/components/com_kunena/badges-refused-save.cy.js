// A save of the badges which the server refuses (a badge without a user group and a rank) keeps the rows of the admin in the form:
// the page showed the saved badges again, and every row added or changed since was lost.
describe('Kunena backend badges: a refused save', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const title = `Cypress badge ${Date.now()}`;
  let params;

  before(() => {
    cy.task('queryDB', "SELECT params FROM #__extensions WHERE element = 'com_kunena' AND type = 'component'").then((rows) => {
      params = rows[0].params;
    });
  });

  after(() => {
    // The params as they were (a refused save writes nothing, a passing one would).
    cy.then(() => cy.task('queryDB', `UPDATE #__extensions SET params = ${JSON.stringify(params)} WHERE element = 'com_kunena' AND type = 'component'`));
  });

  it('shows the rows of the admin again with the error', () => {
    cy.doAdministratorLogin();
    cy.request(`${admin}&view=badges`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({
        method: 'POST',
        url: `${admin}&task=badges.apply`,
        form: true,
        body: { 'jform[badges][badges0][title]': title, 'jform[badges][badges0][color]': '#123456', 'jform[badges][badges0][usergroup]': '', 'jform[badges][badges0][rank]': '', [token]: '1' },
        followRedirect: false,
      });
    });

    cy.visit(`${admin}&view=badges`);
    cy.get('#system-message-container').should('contain', title);
    cy.get('input[name$="[title]"]').then((inputs) => [...inputs].map((input) => input.value)).should('include', title);
  });
});
