// An address of a list of topics without a menu item is redirected to the same list with one. The category of the address was lost on
// the way: an old link to the topics of one category without replies listed those of the whole forum.
describe('Kunena topic lists: the category of an address without a menu item', () => {
  ['mode=noreplies', 'layout=unread'].forEach((list) => {
    it(`stays in the address after the redirect (${list})`, () => {
      cy.request(`/index.php?option=com_kunena&view=topics&${list}&catid=3`).then((response) => {
        // The last one: the address gets its SEF form first, then its menu item.
        expect(response.redirects.length, 'the redirects').to.be.greaterThan(0);
        expect(response.redirects.at(-1)).to.match(/catid[-=]3(\D|$)/);
      });
    });
  });
});
