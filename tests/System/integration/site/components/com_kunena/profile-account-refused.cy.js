// A change of the account which Joomla refuses (here the e-mail address of another account) is said as an error: the user of
// Joomla says a refusal with false, not with an exception, and the page said "Profile saved" while nothing was changed.
describe('Kunena profile: a change of the account which Joomla refuses', () => {
  const base = '/index.php?option=com_kunena';
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  let email;
  let taken;

  before(() => {
    cy.task('queryDB', `SELECT email FROM #__users WHERE id = ${user.id}`).then((rows) => {
      email = rows[0].email;
    });
    cy.task('queryDB', "SELECT email FROM #__users WHERE username = 'ci-admin'").then((rows) => {
      taken = rows[0].email;
    });
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__users SET email = '${email}' WHERE id = ${user.id}`));
  });

  it('says that the account was not saved', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(`${base}&view=user&layout=edit`);
    cy.then(() => cy.get('#kuserform [name="email"]').invoke('val', taken));
    cy.get('#kuserform button[type="submit"]').click();

    cy.get('#system-message-container').should('not.contain', 'Profile saved').and('contain', 'not saved');
    cy.task('queryDB', `SELECT email FROM #__users WHERE id = ${user.id}`).its('0.email').should('eq', email);
  });
});
