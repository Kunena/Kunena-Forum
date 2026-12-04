// The avatar of a user is deleted in the form of the user and by the tool "Clean up a user" (after a spammer). Both deleted the uploaded
// picture, not its resized copies: those could still be opened, and the next avatar of the user (a file of the same name) was shown with
// the copies of the old one. The copies go too.
describe('Kunena backend: a deleted avatar goes with its resized copies', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const root = Cypress.expose('cmsPath');
  const stamp = Date.now();
  const png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
  let id;

  const files = () => ['', 'resized/size36/', 'resized/size200/'].map((folder) => `media/kunena/avatars/${folder}users/avatar${id}.png`);
  // The picture and its copies are gone (the files are removed here, also when a copy was left), and the profile has no avatar.
  const expectGone = () => {
    cy.then(() => cy.task('queryDB', `SELECT avatar FROM #__kunena_users WHERE userid = ${id}`)).then((rows) => expect(rows[0].avatar ?? '', 'the avatar of the profile').to.equal(''));
    cy.then(() => files().forEach((file) => cy.request({ url: `/${file}`, failOnStatusCode: false }).then((response) => {
      cy.task('deleteRelativePath', file);
      expect(response.status, file).to.equal(404);
    })));
  };

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) VALUES ('CI Avatar', 'ci-avatar-${stamp}', 'ci-avatar-${stamp}@example.com', 'x', 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '')`,
    ).then((user) => {
      id = user.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${id}, 2)`);
      cy.task('queryDB', `INSERT INTO #__kunena_users (userid, avatar) VALUES (${id}, 'users/avatar${id}.png')`);
      files().forEach((file) => cy.writeFile(`${root}/${file}`, png, 'base64'));
    });
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.then(() => files().forEach((file) => cy.task('deleteRelativePath', file)));
    cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${id}`);
    cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${id}`);
    cy.task('queryDB', `DELETE FROM #__users WHERE id = ${id}`);
  });

  it('in the form of the user', () => {
    cy.visit(`${admin}&view=user&layout=edit&userid=${id}`);
    cy.get('#deleteAvatar').check({ force: true });
    cy.get('#toolbar-apply button', { timeout: 15000 }).click();
    cy.get('joomla-alert, #system-message-container', { timeout: 15000 }).should('contain.text', 'ed');
    expectGone();
  });

  it('in the clean-up of a user', () => {
    cy.request(`${admin}&view=tools&layout=usercleanup&userid=${id}`).then((page) => cy.request({
      method: 'POST',
      url: `${admin}&view=tools`,
      form: true,
      body: { task: 'tools.cleanupUser', userid: id, profile: 1, [/name="([0-9a-f]{32})" value="1"/.exec(page.body)[1]]: 1 },
    }));
    expectGone();
  });
});
