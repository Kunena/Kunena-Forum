// "Show User Statistics" covers the posts and the type (the rank) of the user: the profile and its summary leave the rank out with
// the option off, the box beside the messages showed it.
describe('Kunena message box: the rank with the user statistics off', () => {
  const old = {};

  before(() => {
    cy.kunena_setOption('showUserStats', '0').then((value) => {
      old.stats = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('showUserStats', old.stats);
  });

  it('shows no rank', () => {
    cy.request('/index.php?option=com_kunena&view=topic&catid=3&id=9').its('body').then((body) => {
      expect(body, 'the topic').to.contain('Which template do you use');
      expect(body, 'the image of a rank').not.to.contain('media/kunena/ranks/');
    });
  });
});
