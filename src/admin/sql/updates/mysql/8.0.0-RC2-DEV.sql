-- The rank of a user holds the id of every rank: it ended at 127, a rank with a higher id was an error or another rank.
ALTER TABLE `#__kunena_users` MODIFY `rank` mediumint NOT NULL default '0';
-- The type of a file is longer than 20 characters (the one of a .docx has 71): some sites which come from 6.0 kept the short column.
UPDATE `#__kunena_attachments` SET `filetype` = '' WHERE `filetype` IS NULL;
ALTER TABLE `#__kunena_attachments` MODIFY `filetype` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;
ALTER TABLE `#__kunena_topics` MODIFY `lock_reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL default '';
-- The params of a topic: the step of 6.2.4 took their NOT NULL away. First the values which are NULL, then the column.
UPDATE `#__kunena_topics` SET `params` = '' WHERE `params` IS NULL;
ALTER TABLE `#__kunena_topics` MODIFY `params` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;
-- The links of a moved topic, which follow its state: every deletion of a topic read the whole table for them.
ALTER TABLE `#__kunena_topics` ADD INDEX `moved_id` (`moved_id`);
