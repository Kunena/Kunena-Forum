// The badge of a tag links to the list of the topics with the tag (ftag). With the reload in the background of the template off
// ("ajaxTopicList"), the filters of the list are off too: the link of the tag showed all the topics of the forum.
describe('Kunena topic lists: the link of a tag without the reload in the background', () => {
  const base = '/index.php?option=com_kunena';
  const stamp = Date.now();
  const params = () => `${Cypress.expose('cmsPath')}/components/com_kunena/template/agora/config/params.ini`;
  const tagged = { id: 2, subject: 'How do I change my avatar?' };
  const untagged = 'Welcome to the forum';
  const old = {};
  let tagId;

  before(() => {
    cy.kunena_setOption('enableTags', '1').then((value) => {
      old.tags = value ?? null;
    });
    cy.kunena_setOption('template', 'agora').then((value) => {
      old.template = value ?? null;
    });
    cy.readFile(params()).then((text) => {
      old.params = text;

      return cy.writeFile(params(), /^ajaxTopicList=.*$/m.test(text) ? text.replace(/^ajaxTopicList=.*$/m, 'ajaxTopicList="0"') : `${text.trimEnd()}\najaxTopicList="0"\n`);
    });
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
    // A public tag (access Public) of the topic.
    cy.task('queryDB', `INSERT INTO #__tags (parent_id, level, path, title, alias, published, access, created_time, modified_time, language, description, images, metadata, metadesc, params, urls)
      VALUES (1, 1, 'nojs-${stamp}', 'Nojs ${stamp}', 'nojs-${stamp}', 1, 1, NOW(), NOW(), '*', '', '', '', '', '', '')`).then((result) => {
      tagId = result.insertId;
      cy.task('queryDB', `INSERT INTO #__contentitem_tag_map (type_alias, core_content_id, content_item_id, tag_id, tag_date, type_id)
        VALUES ('com_kunena.topic', 0, ${tagged.id}, ${tagId}, NOW(), 0)`);
    });
  });

  after(() => {
    cy.then(() => cy.writeFile(params(), old.params));
    cy.kunena_setOption('template', old.template);
    cy.kunena_setOption('enableTags', old.tags);
    cy.task('deleteRelativePath', 'cache/com_kunena_template');
    cy.then(() => {
      if (tagId) {
        cy.task('queryDB', `DELETE FROM #__contentitem_tag_map WHERE tag_id = ${tagId}`);
        cy.task('queryDB', `DELETE FROM #__tags WHERE id = ${tagId}`);
      }
    });
  });

  it('lists only the topics with the tag', () => {
    cy.request(`${base}&view=topics&mode=topics&sel=-1&ftag=${tagId}`).then((page) => {
      expect(page.body, 'the topic with the tag').to.contain(tagged.subject);
      expect(page.body, 'a topic without the tag').not.to.contain(untagged);
    });
  });
});
