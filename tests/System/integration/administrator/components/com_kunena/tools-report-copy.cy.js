// The button of the system report copies it on a site without HTTPS too: the browser has no navigator.clipboard there, so the button
// ended in an error and did nothing.
describe('Kunena backend tools: copy the system report', () => {
  it('selects and copies the report without navigator.clipboard', () => {
    cy.doAdministratorLogin();
    cy.visit('/administrator/index.php?option=com_kunena&view=tools&layout=report', {
      onBeforeLoad(win) {
        Object.defineProperty(win.navigator, 'clipboard', { value: undefined, configurable: true });
        cy.stub(win.document, 'execCommand').as('copy').returns(true);
      },
    });

    cy.get('#link_sel_all').click();
    cy.get('@copy').should('have.been.calledOnceWith', 'copy');
    cy.get('#report_final').should(($report) => {
      const report = $report[0];

      expect(report.value.length, 'the report').to.be.greaterThan(0);
      expect(report.ownerDocument.activeElement, 'the active field').to.equal(report);
      expect([report.selectionStart, report.selectionEnd], 'all of it').to.deep.equal([0, report.value.length]);
    });
  });
});
