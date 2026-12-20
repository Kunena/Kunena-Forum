// The text of a toolbar button keeps its color when the button gets the focus: theme.min.css made it white with !important, on
// the light background of the button. The hover is in the same rules; Cypress cannot hover.
describe('Kunena backend toolbar: the text color of the buttons', () => {
  ['light', 'dark'].forEach((scheme) => {
    it(`keeps the text color of a button with the focus in the ${scheme} scheme`, () => {
      cy.doAdministratorLogin();
      cy.visit('/administrator/index.php?option=com_kunena&view=config');
      cy.get('html').invoke('attr', 'data-color-scheme', scheme);

      // The buttons have a color transition: the color counts when no transition runs any more.
      cy.get('.subhead .btn.btn-success:visible').first().should(($button) => {
        expect($button[0].getAnimations(), 'running transitions').to.have.length(0);
      }).then(($button) => {
        const resting = getComputedStyle($button[0]).color;

        cy.get('.subhead .btn.btn-success:visible').first().focus();
        cy.get('.subhead .btn.btn-success:visible').first().should(($focused) => {
          expect($focused[0].matches(':focus'), 'the button has the focus').to.equal(true);
          expect($focused[0].getAnimations(), 'running transitions').to.have.length(0);
          expect(getComputedStyle($focused[0]).color, 'the text color').to.equal(resting);
        });
      });
    });
  });
});
