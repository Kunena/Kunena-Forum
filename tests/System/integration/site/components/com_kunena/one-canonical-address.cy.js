// The canonical address of a category and of a profile is the one of the links of the forum, whatever address opened the page: each menu item of the forum gave
// a category an original of its own, and each name behind the id (the old one after a rename) gave a profile one.
describe('Kunena: one canonical address', () => {
  const canonical = (address) => cy.request(address).its('body').then((body) => {
    const links = [...new DOMParser().parseFromString(body, 'text/html').querySelectorAll('link[rel="canonical"]')];

    expect(links, address).to.have.length(1);

    return links[0].getAttribute('href');
  });

  it('of a category under the menu item of the index', () => {
    cy.task('queryDB', "SELECT alias FROM #__kunena_categories WHERE published = 1 AND parentid > 0 AND access = 1 AND accesstype = 'joomla.level' ORDER BY id LIMIT 1").then(([category]) => {
      cy.task('queryDB', "SELECT path FROM #__menu WHERE client_id = 0 AND published = 1 AND link LIKE 'index.php?option=com_kunena&view=category&layout=list%' ORDER BY id LIMIT 1").then(([item]) => {
        canonical(`/index.php/${item.path}/${category.alias}`).should('match', new RegExp(`/${category.alias}$`)).and('not.contain', item.path);
      });
    });
  });

  it('of a profile with another name in its address, for a guest and a member', () => {
    cy.request({ url: '/index.php?option=com_kunena&view=user&userid=797' }).then((page) => {
      const address = page.redirects?.length ? page.redirects[page.redirects.length - 1].split(' ')[1] : page.allRequestResponses.at(-1)['Request URL'];

      canonical(address).then((first) => {
        expect(first).to.match(/797-ci-admin$/);
        canonical(address.replace('797-ci-admin', '797-an-old-name')).should('eq', first);
        cy.doFrontendLogin();
        canonical(address).should('eq', first);
      });
    });
  });
});
