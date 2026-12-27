// The option "Deleted Topics: Show" of a menu item of a topic list did nothing: the states were given as one text, which was the state 0.
describe('Kunena menu item of a topic list: show the deleted topics', () => {
  const stamp = Date.now();
  let item;
  const old = {};

  before(() => {
    cy.task('queryDB', "SELECT id, params FROM #__menu WHERE client_id = 0 AND published = 1 AND link LIKE '%option=com_kunena&view=topics&mode=replies%' ORDER BY id LIMIT 1").then((rows) => {
      item = rows[0].id;
      old.params = rows[0].params;

      return cy.task('queryDB', `UPDATE #__menu SET params = '${JSON.stringify({ ...JSON.parse(old.params || '{}'), topics_deletedtopics: '1' })}' WHERE id = ${item}`);
    });
  });

  after(() => {
    cy.then(() => cy.task('queryDB', `UPDATE #__menu SET params = '${old.params}' WHERE id = ${item}`));
  });

  beforeEach(() => {
    cy.task(
      'queryDB',
      `INSERT INTO #__kunena_topics (category_id, subject, icon_id, label_id, locked, hold, ordering, posts, hits, attachments, poll_id, moved_id, first_post_id, first_post_time, first_post_userid, first_post_message, first_post_guest_name, last_post_id, last_post_time, last_post_userid, last_post_message, last_post_guest_name, rating, params) VALUES (3, 'Cypress deleted ${stamp}', 0, 0, 0, 3, 0, 1, 0, 0, 0, 0, 0, UNIX_TIMESTAMP(), 797, 'x', '', 0, UNIX_TIMESTAMP(), 797, 'x', '', 0, '')`,
    );
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE subject = 'Cypress deleted ${stamp}'`);
  });

  const list = () => cy.request(`/index.php?option=com_kunena&view=topics&mode=replies&Itemid=${item}&sel=720`).its('body').then(String);

  it('lists them for the administrator', () => {
    cy.doFrontendLogin();
    list().should('include', `Cypress deleted ${stamp}`);
  });

  it('does not list them for a member', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    list().should('not.include', `Cypress deleted ${stamp}`);
  });
});
