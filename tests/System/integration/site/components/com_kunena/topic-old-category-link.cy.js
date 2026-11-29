// An old link of a topic which was moved since (a bookmark, an e-mail) has the category of before: a category which is gone, or
// which the user may not read. The page was an error (404, 403) for a topic which the user may read; it leads to the topic now.
describe('Kunena topic page: the link with an old category', () => {
  const base = '/index.php?option=com_kunena';

  it('leads to the topic in its own category', () => {
    // Topic 1 (Welcome to the forum) with a category which does not exist.
    cy.request({ url: `${base}&view=topic&catid=99999999&id=1`, failOnStatusCode: false }).then((response) => {
      expect(response.status, 'the page of the topic').to.eq(200);
      expect(response.body).to.contain('Welcome to the forum');
      expect(response.redirects.at(-1), 'the address of the topic').not.to.contain('99999999');
    });
  });
});
