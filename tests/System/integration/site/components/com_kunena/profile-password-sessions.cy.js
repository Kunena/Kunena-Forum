// A new password ends the other sessions of the user, as the profile of Joomla does: a session which another person had (a stolen
// cookie, a computer of a library) stayed logged in after the user changed his password to end it. His own session stays.
describe('Kunena profile: a new password and the other sessions', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const name = `ci-pw-${stamp}`;
  const other = `cypress-other-${stamp}`;
  let id;

  before(() => {
    // A user of his own (the password of ci-user): his password is changed.
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) SELECT 'CI Password', '${name}', '${name}@example.com', password, 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '' FROM #__users WHERE id = 798`,
    ).then((result) => {
      id = result.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${id}, 2)`);
    });
  });

  after(() => {
    cy.then(() => {
      cy.task('queryDB', `DELETE FROM #__session WHERE userid = ${id}`);
      cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${id}`);
      cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${id}`);
      cy.task('queryDB', `DELETE FROM #__users WHERE id = ${id}`);
    });
  });

  it('ends the other sessions and keeps the own one', () => {
    cy.doFrontendLogin(name, 'ci-user-17082005-x', false);
    // The session of another computer.
    cy.then(() => cy.task('queryDB', `INSERT INTO #__session (session_id, client_id, guest, time, data, userid, username) VALUES ('${other}', 0, 0, UNIX_TIMESTAMP(), '', ${id}, '${name}')`));

    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({ method: 'POST', url: `${base}&view=user&task=save`, form: true, body: { userid: id, password: 'NewPassword-12345!', password2: 'NewPassword-12345!', [token]: '1' }, failOnStatusCode: false, followRedirect: false });
    });

    cy.task('queryDB', `SELECT u.password = o.password AS same FROM #__users u, #__users o WHERE u.id = ${id} AND o.id = 798`).its('0.same').should('eq', 0);
    cy.task('queryDB', `SELECT session_id FROM #__session WHERE session_id = '${other}'`).its('length').should('eq', 0);
    cy.task('queryDB', `SELECT COUNT(*) AS n FROM #__session WHERE userid = ${id}`).its('0.n').should('be.greaterThan', 0);
  });
});
