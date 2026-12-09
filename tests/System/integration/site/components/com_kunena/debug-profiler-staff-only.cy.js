// The debug mode and the profiler of Kunena are for the administrators and the global moderators. They were shown to every visitor:
// the paths of the files of the site in the page (<!-- START ... -->) and the panel of the profiler with the queries of the page.
describe('Kunena debug mode and profiler: only for the staff', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const ids = {};
  const old = {};
  const shown = () => cy.request(`${base}&view=category&layout=list`).its('body').then((body) => ({
    debug: String(body).includes('<!-- START '),
    profiler: String(body).includes('class="kprofiler'),
  }));

  before(() => {
    cy.kunena_setOption('debug', '1').then((value) => {
      old.debug = value ?? null;
    });
    cy.kunena_setOption('profiler', '1').then((value) => {
      old.profiler = value ?? null;
    });
  });

  after(() => {
    cy.kunena_setOption('debug', old.debug);
    cy.kunena_setOption('profiler', old.profiler);
  });

  it('are not for a guest and a member', () => {
    shown().should('deep.equal', { debug: false, profiler: false });
    cy.doFrontendLogin('ci-user', 'ci-user-17082005-x', false);
    shown().should('deep.equal', { debug: false, profiler: false });
  });

  it('are for an administrator', () => {
    cy.doFrontendLogin(Cypress.expose('username'), Cypress.expose('password'), false);
    shown().should('deep.equal', { debug: true, profiler: true });
    // The panel has the functions of Kunena which it timed.
    cy.request(`${base}&view=category&layout=list`).its('body').then((body) => {
      expect(/KunenaCategoryHelper::/.test(String(body)), 'a timed function').to.equal(true);
      // The time of the page is started once, by the component (the index of the categories started it again).
      expect(/data-name="total time"[^>]*data-calls="1"/.test(String(body)), 'one start of the time of the page').to.equal(true);
    });
  });
});
