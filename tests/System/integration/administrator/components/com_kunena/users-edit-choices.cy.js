// A save of a user in the backend keeps his choices of the profile: the order of the messages (the list of the form had 0 for
// "first post first" and no 2, which is that choice on the site: the choice of the user was lost at each save), and the layout of
// the topics, which the form does not have.
describe('Kunena backend user edit: the choices of the user', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const choices = () => cy.task('queryDB', `SELECT view, ordering FROM #__kunena_users WHERE userid = ${ids.user}`).then((rows) => rows[0]);

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) SELECT 'CI choices', 'ci-choices-${stamp}', 'ci-choices-${stamp}@example.com', password, 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '' FROM #__users WHERE id = 798`,
    ).then((result) => {
      ids.user = result.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${result.insertId}, 2)`);
      cy.task('queryDB', `INSERT INTO #__kunena_users (userid, posts, view, ordering) VALUES (${result.insertId}, 0, 'threaded', 2)`);
    });
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.then(() => {
      if (ids.user) {
        cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${ids.user}`);
        cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${ids.user}`);
        cy.task('queryDB', `DELETE FROM #__users WHERE id = ${ids.user}`);
      }
    });
  });

  it('keeps the layout of the topics and the order of the messages', () => {
    cy.then(() => cy.visit(`${admin}&view=user&layout=edit&userid=${ids.user}`));
    cy.get('select[name="newOrder"]').should('have.value', '2');
    cy.get('#toolbar-apply button, .button-apply').first().click();
    cy.get('.alert-success, joomla-alert[type="success"]').should('exist');
    choices().should('deep.equal', { view: 'threaded', ordering: 2 });
  });
});
