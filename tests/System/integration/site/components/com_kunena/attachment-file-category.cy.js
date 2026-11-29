// A file which is no image is attached to a post only where the user may attach files: the rule of the category asked whether
// images or files were allowed, so a file uploaded in a category where the user may attach files (a category which he moderates)
// went into a post of a category where he may attach images only.
describe('Kunena attachments: a file in a category with images only', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const subject = `Cypress file category ${stamp}`;
  const user = { name: 'ci-user', password: 'ci-user-17082005-x', id: 798 };
  const old = {};
  const ids = {};

  before(() => {
    cy.kunena_setOption('imageUpload', 'registered').then((value) => {
      old.imageUpload = value ?? null;
    });
    cy.kunena_setOption('fileUpload', 'moderator').then((value) => {
      old.fileUpload = value ?? null;
    });
    cy.kunena_setOption('floodProtection', '0').then((value) => {
      old.flood = value ?? null;
    });
  });

  beforeEach(() => {
    // ci-user moderates category 2, not category 3; his upload waits for its post (mesid 0).
    cy.task('queryDB', `INSERT INTO #__kunena_user_categories (user_id, category_id, role, allreadtime, subscribed, params) VALUES (${user.id}, 2, 1, 0, 0, '')`);
    cy.task('deleteRelativePath', 'cache/kunena');
    // A recent file on the disk: a pending upload without its file is removed by the post.
    cy.task('writeRelativeFile', { path: `media/kunena/attachments/cypress-${stamp}/cypress-${stamp}.zip`, content: 'PK', mode: 0o644 });
    cy.task('queryDB', `INSERT INTO #__kunena_attachments (mesid, userid, protected, hash, size, folder, filetype, filename, filename_real, caption, inline) VALUES (0, ${user.id}, 0, '', 10, 'media/kunena/attachments/cypress-${stamp}', 'application/zip', 'cypress-${stamp}.zip', 'cypress-${stamp}.zip', '', 0)`).then((result) => {
      ids.attachment = result.insertId;
    });
  });

  afterEach(() => {
    cy.task('queryDB', `DELETE FROM #__kunena_attachments WHERE id = ${ids.attachment}`);
    cy.task('deleteRelativePath', `media/kunena/attachments/cypress-${stamp}`);
    cy.task('queryDB', `DELETE FROM #__kunena_user_categories WHERE user_id = ${user.id} AND category_id = 2`);
    cy.task('deleteRelativePath', 'cache/kunena');
    cy.task('queryDB', `SELECT id, thread FROM #__kunena_messages WHERE subject = '${subject}'`).then((rows) => {
      rows.forEach((row) => {
        cy.task('queryDB', `DELETE FROM #__kunena_messages_text WHERE mesid = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_messages WHERE id = ${row.id}`);
        cy.task('queryDB', `DELETE FROM #__kunena_user_topics WHERE topic_id = ${row.thread}`);
        cy.task('queryDB', `DELETE FROM #__kunena_topics WHERE id = ${row.thread}`);
      });
    });
    cy.kunena_fixUserCounters();
    cy.kunena_fixCategoryCounters();
  });

  after(() => {
    cy.kunena_setOption('imageUpload', old.imageUpload);
    cy.kunena_setOption('fileUpload', old.fileUpload);
    cy.kunena_setOption('floodProtection', old.flood);
  });

  it('does not attach the file to a post of category 3', () => {
    cy.doFrontendLogin(user.name, user.password, false);
    cy.request(`${base}&view=home`).then((page) => {
      const token = /name="([0-9a-f]{32})" value="1"/.exec(page.body)[1];

      cy.request({
        method: 'POST',
        url: `${base}&view=topic&task=post`,
        form: true,
        body: { catid: 3, subject, message: 'A post with a file.', [`attachments[${ids.attachment}]`]: '1', [`attachment[${ids.attachment}]`]: '1', [token]: '1' },
        failOnStatusCode: false,
        followRedirect: false,
      });
    });

    cy.task('queryDB', `SELECT id FROM #__kunena_messages WHERE subject = '${subject}'`).its('length').should('eq', 1);
    cy.then(() => cy.task('queryDB', `SELECT mesid FROM #__kunena_attachments WHERE id = ${ids.attachment}`)).its('0.mesid').should('eq', 0);
  });
});
