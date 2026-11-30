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

  // A new password typed in one field only (the other one forgotten) is a mismatch, as two different ones: it was dropped, and the
  // page said "Profile saved" with the old password.
  it('says that a password in one field only does not match', () => {
    let hash;

    cy.task('queryDB', `SELECT password FROM #__users WHERE id = ${user.id}`).then((rows) => {
      hash = rows[0].password;
    });
    cy.doFrontendLogin(user.name, user.password, false);
    cy.visit(`${base}&view=user&layout=edit`);
    cy.then(() => cy.get('#kuserform [name="password"]').invoke('val', 'A-new-password-17'));
    cy.get('#kuserform button[type="submit"]').click();

    cy.get('#system-message-container').should('not.contain', 'Profile saved').and('contain', 'do not match');
    cy.task('queryDB', `SELECT password FROM #__users WHERE id = ${user.id}`).then((rows) => {
      expect(rows[0].password, 'the password').to.eq(hash);
    });
  });
});
