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
        // The file of the test of the avatar, also when the test failed.
        cy.task('deleteRelativePath', `media/kunena/avatars/users/avatar${ids.user}.png`);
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

  // An address of a website longer than its 50 characters is not saved, as on the site, and the admin is told: the save cleared
  // the address of the user and said it was saved.
  it('keeps the address of the website when the new one is too long', () => {
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_users SET websiteurl = 'https://www.kunena.org' WHERE userid = ${ids.user}`));
    cy.then(() => cy.visit(`${admin}&view=user&layout=edit&userid=${ids.user}`));
    cy.get('#social-url').invoke('removeAttr', 'maxlength').invoke('val', `https://www.example.com/${'a'.repeat(60)}`);
    cy.get('#toolbar-apply button, .button-apply').first().click();
    cy.contains('is longer than 50 characters').should('exist');
    cy.then(() => cy.task('queryDB', `SELECT websiteurl FROM #__kunena_users WHERE userid = ${ids.user}`)).then((rows) => {
      expect(rows[0].websiteurl, 'the address of the website').to.eq('https://www.kunena.org');
    });
  });

  // The delete of his avatar deletes the file of his upload, as on the site: the file stayed in the media folder.
  it('deletes the file of the avatar which he uploaded', () => {
    const file = () => `E:/www/apache/htdocs/tests/media/kunena/avatars/users/avatar${ids.user}.png`;

    cy.then(() => cy.writeFile(file(), 'x'));
    cy.then(() => cy.task('queryDB', `UPDATE #__kunena_users SET avatar = 'users/avatar${ids.user}.png' WHERE userid = ${ids.user}`));
    cy.then(() => cy.visit(`${admin}&view=user&layout=edit&userid=${ids.user}`));
    cy.get('#deleteAvatar').check({ force: true });
    cy.get('#toolbar-apply button, .button-apply').first().click();
    cy.get('.alert-success, joomla-alert[type="success"]').should('exist');
    cy.then(() => cy.task('queryDB', `SELECT avatar FROM #__kunena_users WHERE userid = ${ids.user}`)).then((rows) => {
      expect(rows[0].avatar, 'the avatar of the profile').to.eq('');
    });
    cy.then(() => cy.readFile(file()).should('not.exist'));
  });
});
