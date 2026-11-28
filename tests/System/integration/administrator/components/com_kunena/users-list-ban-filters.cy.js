// The filters of the list of the users in the backend follow the columns of the list. "Banned" is the ban of the forum (the column
// asks KunenaUser::isBanned(), which does not count the block of Joomla): an account which waits for its activation was listed as
// banned for ever, with the icon "not banned", and was missing from the users who are not banned. "Moderator: No" lists also the
// users who have no profile of the forum yet (no row): they were left out.
describe('Kunena backend users: the filters of the ban and of the moderators', () => {
  const admin = '/administrator/index.php?option=com_kunena&view=users';
  const stamp = Date.now();
  const name = `ci-filter-${stamp}`;
  const ids = {};

  const listed = (filters) => cy.request(`${admin}&filter[search]=${name}&${filters}&list[limit]=20`).its('body').then((body) => String(body).includes(`title="${name} "`));

  beforeEach(() => {
    // A user who waits for his activation (blocked in Joomla), with no profile of the forum.
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) VALUES ('${name}', '${name}', '${name}@example.com', '', 1, 0, NOW(), NULL, 'x', '{}', NULL, 0, '', '', 0, '')`,
    ).then((result) => {
      ids.user = result.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${result.insertId}, 2)`);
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
    // The filters stay in the state of the session: the next visit of the list has none.
    cy.request(`${admin}&filter[search]=&filter[banned]=&filter[moderator]=`);
  });

  it('lists a blocked account without a ban with the users who are not banned', () => {
    listed('filter[banned]=0').should('eq', true);
    listed('filter[banned]=1').should('eq', false);
  });

  it('lists a user without a profile of the forum with the users who are no moderators', () => {
    listed('filter[moderator]=0').should('eq', true);
    listed('filter[moderator]=1').should('eq', false);
  });
});
