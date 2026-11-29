// A new e-mail address follows the rule of the domains of com_users (Users: Options, allowed and refused domains), as the profile
// of Joomla: the rule is one of the form of Joomla, which Kunena does not use, so an address of a refused domain was saved.
describe('Kunena profile: the refused domains of the e-mail address', () => {
  const base = '/index.php?option=com_kunena';
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const old = {};

  before(() => {
    cy.task('queryDB', "SELECT params FROM #__extensions WHERE element = 'com_users' AND type = 'component'").then((rows) => {
      old.params = rows[0].params;
    });
    cy.task('queryDB', `SELECT email FROM #__users WHERE id = ${user.id}`).then((rows) => {
      old.email = rows[0].email;
    });
    cy.task('queryDB', "UPDATE #__extensions SET params = JSON_SET(params, '$.domains', JSON_OBJECT('domains0', JSON_OBJECT('name', 'refused.test', 'rule', '0'))) WHERE element = 'com_users' AND type = 'component'");
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__extensions SET params = ${JSON.stringify(old.params)} WHERE element = 'com_users' AND type = 'component'`));
    cy.then(() => cy.task('queryDB', `UPDATE #__users SET email = '${old.email}' WHERE id = ${user.id}`));
  });

  it('refuses an address of a refused domain', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=user&task=save`, form: true, body: { userid: user.id, email: 'ci-user@refused.test', [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    cy.task('queryDB', `SELECT email FROM #__users WHERE id = ${user.id}`).its('0.email').should('eq', old.email);
  });
});
