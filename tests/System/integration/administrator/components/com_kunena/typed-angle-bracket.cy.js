// A "<" which the administrator types is text. The filter of Joomla for a string takes "<3" for the start of a tag: the smiley "<3" was
// saved as "3" (and every number 3 of the posts became a heart), and a save of a user in the backend cut his signature there.
describe('Kunena backend: a typed "<"', () => {
  const base = '/administrator/index.php?option=com_kunena';
  const user = 798;
  const old = {};
  const signature = 'I <3 Kunena,\na < b and c > d';

  const tokenOf = (html) => /name="([0-9a-f]{32})" value="1"/.exec(html)[1];

  before(() => {
    cy.task('queryDB', `SELECT signature FROM #__kunena_users WHERE userid = ${user}`).then((rows) => {
      old.signature = rows[0].signature;
    });
  });

  afterEach(() => {
    cy.task('queryDB', "DELETE FROM #__kunena_smileys WHERE code IN ('<3zq', '3zq')");
    cy.task('queryDB', `UPDATE #__kunena_users SET signature = ${old.signature === null ? 'NULL' : `'${String(old.signature).replaceAll("'", "''")}'`} WHERE userid = ${user}`);
  });

  beforeEach(() => cy.doAdministratorLogin());

  it('keeps it in the code of a smiley', () => {
    cy.task('queryDB', 'SELECT location FROM #__kunena_smileys LIMIT 1').then((rows) => cy.request(`${base}&view=smiley&layout=add`).then((page) => cy.request({
      method: 'POST', url: base, form: true, followRedirect: false,
      body: { view: 'smilies', task: 'smilies.save', smileyCode: '<3zq', smiley_url: rows[0].location, [tokenOf(page.body)]: '1' },
    })));
    cy.task('queryDB', "SELECT code FROM #__kunena_smileys WHERE code LIKE '%3zq'").then((rows) => {
      expect(rows.map((row) => row.code)).to.deep.eq(['<3zq']);
    });
  });

  it('keeps the signature of a user', () => {
    cy.request(`${base}&view=user&layout=edit&userid=${user}`).then((page) => {
      const form = new DOMParser().parseFromString(page.body, 'text/html').querySelector('#kunena-admin form, form[name="adminForm"], form#adminForm');
      const body = Object.fromEntries([...new FormData(form)].filter(([, value]) => typeof value === 'string'));

      return cy.request({
        method: 'POST', url: base, form: true, followRedirect: false,
        body: { ...body, task: 'user.save', uid: user, signature: signature.replaceAll('\n', '\r\n') },
      });
    });
    cy.task('queryDB', `SELECT signature FROM #__kunena_users WHERE userid = ${user}`).then((rows) => {
      expect(rows[0].signature).to.eq(signature);
    });
  });
});
