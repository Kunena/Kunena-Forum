// A moderator cannot be ignored: the members need to hear from him. That was so for the global moderators only, a moderator of one category
// could be ignored, and his posts were folded and his topics left out for that member, also in his own category.
describe('Kunena ignore: a moderator of a category', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const moderator = 798;

  before(() => {
    cy.kunena_setOption('enableIgnore', '1').then((value) => {
      old.enableIgnore = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('enableIgnore', old.enableIgnore);
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE user_id = ${moderator} AND category_id = 3`);
  });

  it('has no button to ignore him', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    cy.request(`${base}&view=user&userid=${moderator}`).its('body').should('match', /task(=|-)ignore/);
    cy.task('queryDB', `INSERT INTO #__kunena_user_categories (user_id, category_id, role, allreadtime, subscribed, params) VALUES (${moderator}, 3, 1, 0, 0, '') ON DUPLICATE KEY UPDATE role = 1`);
    cy.request(`${base}&view=user&userid=${moderator}`).its('body').should('not.match', /task(=|-)ignore/);
  });
});
