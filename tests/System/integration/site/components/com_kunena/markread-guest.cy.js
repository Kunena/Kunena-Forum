// A visitor has no read marks: "mark all read" (any visitor has a token) told him that the session could not be saved.
describe('Kunena mark all read: a visitor', () => {
  const base = '/index.php?option=com_kunena';

  it('gets no error', () => {
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)?.[1] ?? 'x';

      cy.request({ url: `${base}&view=category&task=markread&${token}=1`, failOnStatusCode: false, followRedirect: false });
    });
    cy.visit(`${base}&view=home`);
    cy.get('#system-message-container').should('not.contain', 'Failed to save session');
  });
});
