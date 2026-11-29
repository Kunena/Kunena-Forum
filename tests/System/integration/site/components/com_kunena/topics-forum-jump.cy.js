// The lists of the topics (recent, unread, the topics of a user) show the forum jump when the option is on, as their layouts ask:
// the controllers took a list without the option "embedded" as embedded, so the forum jump never showed on these pages, and the
// page of the topics of a user took the short address of the "more" link of a tab for its pages (without its filters).
describe('Kunena topic lists: the forum jump', () => {
  const base = '/index.php?option=com_kunena';

  // All times (sel=-1): the topics of the test site are older than the time of the list, and an empty list has no forum jump.
  it('shows the forum jump on the list of the recent topics', () => {
    cy.request(`${base}&view=topics&layout=default&sel=-1`).its('body').should('include', 'id="jumpto"');
  });

  it('shows the forum jump on the list of the topics of a user', () => {
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    cy.request(`${base}&view=topics&layout=user&mode=default&sel=-1`).its('body').should('include', 'id="jumpto"');
  });
});
