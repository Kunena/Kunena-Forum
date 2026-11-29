// A save of the social websites which the server refuses (a key which is not valid) keeps the rows of the admin in the form: the
// page showed the saved websites again, and every row added or changed since was lost.
describe('Kunena backend socials: a refused save', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const title = `Cypress social ${Date.now()}`;
  let params;

  before(() => {
    cy.task('queryDB', "SELECT params FROM #__extensions WHERE element = 'com_kunena' AND type = 'component'").then((rows) => {
      params = rows[0].params;
    });
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__extensions SET params = ${JSON.stringify(params)} WHERE element = 'com_kunena' AND type = 'component'`));
  });

  it('shows the rows of the admin again with the error', () => {
    cy.doAdministratorLogin();
    cy.request(`${admin}&view=socials`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({
        method: 'POST',
        url: `${admin}&task=socials.apply`,
        form: true,
        body: { 'jform[socials][socials0][key]': 'not valid!', 'jform[socials][socials0][title]': title, 'jform[socials][socials0][url]': 'https://example.org/##VALUE##', 'jform[socials][socials0][enabled]': '1', [token]: '1' },
        followRedirect: false,
      });
    });

    cy.visit(`${admin}&view=socials`);
    cy.get('#system-message-container').should('contain', 'not valid!');
    cy.get('input[name$="[title]"]').then((inputs) => [...inputs].map((input) => input.value)).should('include', title);
  });
});
