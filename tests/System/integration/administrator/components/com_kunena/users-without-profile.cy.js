// The buttons of the backend user list for a user of Joomla who has no profile of the forum yet (on the site before the forum was
// installed, never visited it): the profile is made, and the moderator right, the ban and the block are given. They refused him
// ("not a user", "failed"), and the batch of the moderators said "done" without giving the right.
describe('Kunena backend users: a user without a profile of the forum', () => {
  const admin = '/administrator/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const send = (task, body = {}) => cy.request(`${admin}&view=users`).then((page) => {
    const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

    return cy.request({ method: 'POST', url: `${admin}&task=users.${task}`, form: true, body: { 'cid[]': ids.user, ...body, [token]: '1' }, followRedirect: false });
  });
  const query = (sql) => cy.task('queryDB', sql).then((rows) => Number(Object.values(rows[0])[0]));

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__users (name, username, email, password, block, sendEmail, registerDate, lastvisitDate, activation, params, lastResetTime, resetCount, otpKey, otep, requireReset, authProvider) SELECT 'CI Noprofile', 'ci-noprofile-${stamp}', 'ci-noprofile-${stamp}@example.com', password, 0, 0, NOW(), NULL, '', '{}', NULL, 0, '', '', 0, '' FROM #__users WHERE id = 798`,
    ).then((result) => {
      ids.user = result.insertId;
      cy.task('queryDB', `INSERT INTO #__user_usergroup_map (user_id, group_id) VALUES (${result.insertId}, 2)`);
    });
    cy.doAdministratorLogin();
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE user_id = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__kunena_users_banned WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__kunena_users WHERE userid = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__user_usergroup_map WHERE user_id = ${ids.user}`);
    cy.task('queryDB', `DELETE FROM #__users WHERE id = ${ids.user}`);
  });

  it('bans the user', () => {
    cy.then(() => query(`SELECT COUNT(*) FROM #__kunena_users WHERE userid = ${ids.user}`)).should('eq', 0);
    cy.then(() => send('ban'));
    cy.then(() => query(`SELECT COUNT(*) FROM #__kunena_users_banned WHERE userid = ${ids.user} AND expiration > NOW()`)).should('eq', 1);
  });

  it('blocks the user', () => {
    cy.then(() => send('block'));
    cy.then(() => query(`SELECT COUNT(*) FROM #__kunena_users_banned WHERE userid = ${ids.user} AND blocked = 1`)).should('eq', 1);
  });

  it('makes the user a global moderator', () => {
    cy.then(() => send('moderate'));
    cy.then(() => query(`SELECT COUNT(*) FROM #__kunena_user_categories WHERE user_id = ${ids.user} AND category_id = 0 AND role = 1`)).should('eq', 1);
  });

  it('makes the user a moderator with the batch', () => {
    cy.then(() => send('batchmoderators', { 'catid[]': 2 }));
    cy.then(() => query(`SELECT COUNT(*) FROM #__kunena_user_categories WHERE user_id = ${ids.user} AND category_id = 2 AND role = 1`)).should('eq', 1);
  });
});
