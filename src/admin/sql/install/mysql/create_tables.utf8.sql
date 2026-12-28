CREATE TABLE IF NOT EXISTS `#__kunena_aliases`
(
    `alias` varchar(191) NOT NULL,
    `type`  varchar(10)  NOT NULL,
    `item`  varchar(32)  NOT NULL,
    `state` tinyint(4)   NOT NULL default '0',
    PRIMARY KEY (`alias`),
    KEY `state` (state),
    KEY `item` (item),
    KEY `type` (type)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_announcement`
(
    `id`           int(3)     NOT NULL auto_increment,
    `title`        tinytext   NOT NULL,
    `created_by`   int(11)    NOT NULL default '0',
    `sdescription` text       NOT NULL,
    `description`  text       NOT NULL,
    `created`      datetime   NOT NULL DEFAULT '1000-01-01 00:00:00',
    `published`    tinyint(1) NOT NULL default '0',
    `publish_up`   datetime   NOT NULL DEFAULT '1000-01-01 00:00:00',
    `publish_down` datetime   NOT NULL DEFAULT '1000-01-01 00:00:00',
    `ordering`     tinyint(4) NOT NULL default '0',
    `showdate`     tinyint(1) NOT NULL default '1',
    PRIMARY KEY (id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_attachments`
(
    `id`            int(11)      NOT NULL auto_increment,
    `mesid`         int(11)      NOT NULL default '0',
    `userid`        int(11)      NOT NULL default '0',
    `protected`     tinyint(4)   NOT NULL default '0',
    `hash`          char(32)     NULL,
    `size`          int(11)      NULL,
    `folder`        varchar(191) NOT NULL,
    `filetype`      varchar(100)  NOT NULL,
    `filename`      varchar(190) NOT NULL,
    `filename_real` varchar(190) NOT NULL default ''
        COMMENT 'Filename for downloads',
    `caption`       varchar(191) NOT NULL default '',
    `inline`        tinyint(4)   NOT NULL default '0',
    `status`        tinyint(4)  NOT NULL default '0',
    PRIMARY KEY (id),
    KEY `mesid` (mesid),
    KEY `userid` (userid),
    KEY `hash` (hash),
    KEY `filename` (filename),
    KEY `filename_real` (filename_real)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_categories`
(
    `id`               int(11)      NOT NULL auto_increment,
    `parentid`         int			DEFAULT '0',
    `name`             tinytext     NULL,
    `alias`            varchar(191) NOT NULL,
    `icon`             varchar(50)  NOT NULL,
    `icon_id`          tinyint(4)   NOT NULL default '0',
    `locked`           tinyint(4)   NOT NULL default '0',
    `accesstype`       varchar(20)  NOT NULL default 'joomla.level',
    `access`           int(11)      NOT NULL default '0',
    `pubAccess`        int			NOT NULL DEFAULT '1',
    `pubRecurse`       tinyint		DEFAULT '1',
    `adminAccess`      int			NOT NULL DEFAULT '0',
    `adminRecurse`     tinyint		DEFAULT '1',
    `ordering`         int(11)      NOT NULL default '0',
    `published`        tinyint(4)   NOT NULL default '0',
    `channels`         text         NULL,
    `checked_out`      int(11)      NOT NULL default '0',
    `checked_out_time` datetime 	NOT NULL DEFAULT '1000-01-01 00:00:00',
    `review`           tinyint(4)   NOT NULL default '0',
    `allowAnonymous`   tinyint 		NOT NULL DEFAULT '0',
    `postAnonymous`    tinyint      NOT NULL DEFAULT '0',
    `hits`             int(11)      NOT NULL default '0',
    `description`      text         NOT NULL,
    `headerdesc`       text         NOT NULL,
    `topictemplate`    text         NOT NULL,
    `class_sfx`        varchar(20)  NOT NULL,
    `allowPolls`       tinyint		NOT NULL DEFAULT '0',
    `topicOrdering`    varchar(16)  NOT NULL default 'lastpost',
    `iconset`          varchar(191) NULL     DEFAULT 'default',
    `numTopics`        mediumint(8) NOT NULL default '0',
    `numPosts`         mediumint(8) NOT NULL default '0',
    `last_topic_id`    int(11)      NOT NULL default '0',
    `last_post_id`     int(11)      NOT NULL default '0',
    `last_post_time`   int(11)      NOT NULL default '0',
    `params`           text         NOT NULL,
    `allowRatings`     tinyint		NOT NULL DEFAULT '0',
    `language`         varchar(7)   NOT NULL DEFAULT '*',
    PRIMARY KEY (id),
    KEY `parentid` (parentid),
    KEY `category_access` (accesstype, access),
    KEY `published_pubaccess_id` (published, pubAccess, id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_categories_translations`
(
    `category_id` int(11)      NOT NULL,
    `language`    varchar(7)   NOT NULL,
    `name`        tinytext     NULL,
    `description` text         NULL,
    `headerdesc`  text         NULL,
    PRIMARY KEY (`category_id`, `language`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_karma`
(
    `id`     int(11) NOT NULL AUTO_INCREMENT,
    `userid` int(11) NOT NULL,
    `target_userid` int(11) NOT NULL,
    `time` int(11) NOT NULL,
    PRIMARY KEY (id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_topics`
(
    `id`                    int(11)    NOT NULL auto_increment,
    `category_id`           int(11)    NOT NULL default '0',
    `subject`               tinytext   NULL,
    `icon_id`               int(11)    NOT NULL default '0',
    `label_id`              int(11)    NOT NULL default '0',
    `locked`                tinyint(4) NOT NULL default '0',
    `lock_reason`           varchar(255) NOT NULL default '',
    `answer_id`             int(11) NOT NULL default '0',
    `hold`                  tinyint(4) NOT NULL default '0',
    `ordering`              int(11)    NOT NULL default '0',
    `posts`                 int(11)    NOT NULL default '0',
    `hits`                  int(11)    NOT NULL default '0',
    `attachments`           int(11)    NOT NULL default '0',
    `poll_id`               int(11)    NOT NULL default '0',
    `moved_id`              int(11)    NOT NULL default '0',
    `first_post_id`         int(11)    NOT NULL default '0',
    `first_post_time`       int(11)    NOT NULL default '0',
    `first_post_userid`     int(11)    NOT NULL default '0',
    `first_post_message`    mediumtext NULL,
    `first_post_guest_name` tinytext   NULL,
    `last_post_id`          int(11)    NOT NULL default '0',
    `last_post_time`        int(11)    NOT NULL default '0',
    `last_post_userid`      int(11)    NOT NULL default '0',
    `last_post_message`     mediumtext NULL,
    `last_post_guest_name`  tinytext   NULL,
    `rating`                tinyint(6) NOT NULL default '0',
    `params`                text       CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    `language`              varchar(7) NOT NULL DEFAULT '*',
    PRIMARY KEY (id),
    KEY `category_id` (category_id),
    KEY `language` (language),
    KEY `locked` (locked),
    KEY `hold` (hold),
    KEY `posts` (posts),
    KEY `hits` (hits),
    KEY `first_post_userid` (first_post_userid),
    KEY `last_post_userid` (last_post_userid),
    KEY `first_post_time` (first_post_time),
    KEY `last_post_time` (last_post_time),
    KEY `last_post_id` (last_post_id),
    KEY `moved_id` (moved_id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_messages`
(
    `id`              int(11)      NOT NULL auto_increment,
    `parent`          int(11)      NULL     default '0',
    `thread`          int(11)      NULL     default '0',
    `catid`           int(11)      NOT NULL default '0',
    `name`            tinytext     NULL,
    `userid`          int(11)      NOT NULL default '0',
    `email`           tinytext     NULL,
    `subject`         tinytext     NULL,
    `time`            int(11)      NOT NULL default '0',
    `ip`              varchar(128) NULL,
    `topic_emoticon`  int(11)      NOT NULL default '0',
    `locked`          tinyint(4)   NOT NULL default '0',
    `hold`            tinyint(4)   NOT NULL default '0',
    `ordering`        int(11)      NULL     default '0',
    `hits`            int(11)      NULL     default '0',
    `moved`           tinyint(4)   NULL     default '0',
    `deleted_time`    int(11)      NOT NULL default '0',
    `modified_by`     int(7)       NULL,
    `modified_time`   int(11)      NULL,
    `modified_reason` tinytext     NULL,
    `scheduled_time`  int(11)      NOT NULL default '0',
    `scheduled_review` tinyint(4)  NOT NULL default '0',
    `notified`        tinyint(4)   NOT NULL default '0',
    PRIMARY KEY (id),
    KEY `thread_hold_time` (thread, hold, time, id, moved),
    KEY `ip_userid` (ip, userid),
    KEY `userid` (userid),
    KEY `locked` (locked),
    KEY `parent_hits` (parent, hits),
    KEY `catid_parent` (catid, parent),
    KEY `time_hold` (time, hold),
    KEY `hold` (hold)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_messages_text`
(
    `mesid`   int(11)    NOT NULL default '0',
    `message` mediumtext NOT NULL,
    PRIMARY KEY (mesid)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;
    

CREATE TABLE IF NOT EXISTS `#__kunena_polls`
(
    `id`             int(11)      NOT NULL auto_increment,
    `title`          varchar(150) NOT NULL,
    `threadid`       int(11)      NOT NULL,
    `polltimetolive` datetime NOT NULL DEFAULT '1000-01-01 00:00:00',
    PRIMARY KEY (id),
    KEY `threadid` (threadid)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_polls_options`
(
    `id`     int(11)      NOT NULL auto_increment,
    `pollid` int(11)      NULL,
    `text`   varchar(100) NULL,
    `votes`  int(11)      NULL,
    PRIMARY KEY (id),
    KEY `pollid` (pollid)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_polls_users`
(
    `pollid`   int(11)   NOT NULL,
    `userid`   int(11)   NOT NULL,
    `votes`    int(11)   NULL,
    `lasttime` datetime  NOT NULL DEFAULT '1000-01-01 00:00:00',
    `lastvote` int(11)   NULL,
    PRIMARY KEY (`pollid`, `userid`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_private`
(
    `id`          int(11)    NOT NULL auto_increment,
    `parent_id`   int(11)    NOT NULL default '0',
    `author_id`   int(11)    NOT NULL default '0',
    `created_at`  datetime   NOT NULL,
    `attachments` tinyint(4) NOT NULL default '0',
    `subject`     tinytext   NOT NULL,
    `body`        text       NOT NULL,
    `params`      text       NOT NULL,
    PRIMARY KEY (`id`),
    KEY `parent_id` (`parent_id`),
    KEY `author_id` (`author_id`),
    KEY `created_at` (`created_at`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_private_attachment_map`
(
    `private_id`    int(11) NOT NULL,
    `attachment_id` int(11) NOT NULL,
    PRIMARY KEY (`private_id`, `attachment_id`),
    KEY `attachment_id` (`attachment_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_private_post_map`
(
    `private_id` int(11) NOT NULL,
    `message_id` int(11) NOT NULL,
    PRIMARY KEY (`private_id`, `message_id`),
    KEY `message_id` (`message_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_private_user_map`
(
    `private_id` int(11)  NOT NULL,
    `user_id`    int(11)  NOT NULL,
    `read_at`    datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `replied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`private_id`, `user_id`),
    KEY `user_id` (`user_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_ranks`
(
    `rankId`      mediumint UNSIGNED NOT NULL AUTO_INCREMENT,
    `rankTitle`   varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
    `rankMin`     mediumint UNSIGNED NOT NULL DEFAULT '0',
    `rankSpecial` tinyint UNSIGNED NOT NULL DEFAULT '0',
    `rankImage`   varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    PRIMARY KEY (rankId)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_rate`
(
    `id`       int(11)               NOT NULL auto_increment,
    `topic_id` int(11)               NULL,
    `userid`   int(11)               NULL,
    `rate`     mediumint(8) unsigned NOT NULL default '0',
    `time`     datetime 			 NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY `topic_user` (`topic_id`, `userid`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_sessions`
(
    `userid`     int(11) NOT NULL default '0',
    `allowed`    text    NULL,
    `lasttime`   int(11) NOT NULL default '0',
    `readtopics` text    NULL,
    `currvisit`  int(11) NOT NULL default '0',
    PRIMARY KEY (userid),
    KEY `currvisit` (currvisit)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_smileys`
(
    `id`           int(4)      NOT NULL auto_increment,
    `code`         varchar(12) NOT NULL default '',
    `location`     varchar(50) NOT NULL default '',
    `emoticonbar`  tinyint(4)  NOT NULL default '0',
    `ordering`     int(11)     NOT NULL default '0',
    PRIMARY KEY (id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_thankyou`
(
    `postid`       int(11)  NOT NULL,
    `userid`       int(11)  NOT NULL,
    `targetuserid` int(11)  NOT NULL,
    `time`         datetime NOT NULL,
    PRIMARY KEY (`postid`, `userid`),
    KEY `userid` (userid),
    KEY `targetuserid` (targetuserid)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_warnings`
(
    `id`           int(11)      NOT NULL AUTO_INCREMENT,
    `user_id`      int(11)      NOT NULL,
    `moderator_id` int(11)      NOT NULL DEFAULT 0,
    `message_id`   int(11)      NOT NULL DEFAULT 0,
    `points`       tinyint(4)   NOT NULL DEFAULT 1,
    `reason`       varchar(255) NOT NULL DEFAULT '',
    `created_time` int(11)      NOT NULL DEFAULT 0,
    `expires_time` int(11)      NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `user_id` (`user_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_bookmarks`
(
    `user_id`      int(11) NOT NULL,
    `message_id`   int(11) NOT NULL,
    `created_time` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`user_id`, `message_id`),
    KEY `message_id` (`message_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_digest`
(
    `user_id`      int(11) NOT NULL,
    `message_id`   int(11) NOT NULL,
    `created_time` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`user_id`, `message_id`),
    KEY `message_id` (`message_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_messages_history`
(
    `id`          int(11)      NOT NULL AUTO_INCREMENT,
    `message_id`  int(11)      NOT NULL,
    `edited_by`   int(11)      NOT NULL DEFAULT 0,
    `edited_time` int(11)      NOT NULL DEFAULT 0,
    `reason`      varchar(255) NOT NULL DEFAULT '',
    `subject`     varchar(255) NOT NULL DEFAULT '',
    `message`     mediumtext   NOT NULL,
    PRIMARY KEY (`id`),
    KEY `message_id` (`message_id`),
    KEY `edited_by` (`edited_by`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_reactions`
(
    `message_id`   int(11)       NOT NULL,
    `user_id`      int(11)       NOT NULL,
    `reaction`     varbinary(64) NOT NULL,
    `created_time` int(11)       NOT NULL DEFAULT 0,
    PRIMARY KEY (`message_id`, `user_id`),
    KEY `user_id` (`user_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_thankyou_rewards`
(
    `message_id` int(11) NOT NULL,
    `user_id`    int(11) NOT NULL,
    PRIMARY KEY (`message_id`, `user_id`),
    KEY `user_id` (`user_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_user_categories`
(
    `user_id`     int(11)    NOT NULL,
    `category_id` int(11)    NOT NULL,
    `role`        tinyint(4) NOT NULL default '0',
    `allreadtime` int(11)    NOT NULL default '0',
    `subscribed`  tinyint(4) NOT NULL default '0',
    `params`      text       NULL,
    PRIMARY KEY (user_id, category_id),
    KEY `category_subscribed` (category_id, subscribed),
    KEY `role` (role)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_drafts`
(
    `id`            int(11)      NOT NULL AUTO_INCREMENT,
    `user_id`       int(11)      NOT NULL,
    `catid`         int(11)      NOT NULL DEFAULT 0,
    `parent_id`     int(11)      NOT NULL DEFAULT 0,
    `topic_id`      int(11)      NOT NULL DEFAULT 0,
    `message_id`    int(11)      NOT NULL DEFAULT 0,
    `subject`       varchar(255) NOT NULL DEFAULT '',
    `message`       mediumtext   NOT NULL,
    `fields`        mediumtext   NOT NULL,
    `created_time`  int(11)      NOT NULL DEFAULT 0,
    `modified_time` int(11)      NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `user_modified` (`user_id`, `modified_time`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_user_follow`
(
    `user_id`      int(11) NOT NULL,
    `followed_id`  int(11) NOT NULL,
    `created_time` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`user_id`, `followed_id`),
    KEY `followed_id` (`followed_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_user_ignore`
(
    `user_id`      int(11) NOT NULL,
    `ignored_id`   int(11) NOT NULL,
    `created_time` int(11) NOT NULL DEFAULT 0,
    PRIMARY KEY (`user_id`, `ignored_id`),
    KEY `ignored_id` (`ignored_id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_user_read`
(
    `user_id`     int(11) NOT NULL,
    `topic_id`    int(11) NOT NULL,
    `category_id` int(11) NOT NULL,
    `message_id`  int(11) NOT NULL,
    `time`        int(11) NOT NULL,
    PRIMARY KEY (`user_id`, `topic_id`),
    KEY `category_user_id` (category_id, user_id),
    KEY `time` (time)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_user_topics`
(
    `user_id`      int(11)      NOT NULL default '0',
    `topic_id`     int(11)      NOT NULL default '0',
    `category_id`  int(11)      NOT NULL,
    `posts`        mediumint(8) NOT NULL default '0',
    `last_post_id` int(11)      NOT NULL default '0',
    `owner`        tinyint(4)   NOT NULL default '0',
    `favorite`     tinyint(4)   NOT NULL default '0',
    `subscribed`   tinyint(4)   NOT NULL default '0',
    `params`       text         NULL,
    PRIMARY KEY (`user_id`, `topic_id`),
    KEY `topic_id` (topic_id),
    KEY `posts` (posts),
    KEY `owner` (owner),
    KEY `favorite` (favorite),
    KEY `subscribed` (subscribed)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_users`
(
    `userid`           int(11)      NOT NULL default '0',
    `status`           tinyint(1)   NOT NULL DEFAULT '0',
    `status_text`      varchar(191) NOT NULL DEFAULT '',
    `view`             varchar(8)   NOT NULL default '',
    `signature`        text         NULL,
    `moderator`        int(11)      NULL     default '0',
    `banned`           datetime     DEFAULT '1000-01-01 00:00:00',
    `ordering`         int(11)      NULL     default '0',
    `posts`            int(11)      NULL     default '0',
    `avatar`           varchar(191) NULL,
    `timestamp`        int(11)      NULL     default '0',
    `karma`            int(11)      NULL     default '0',
    `group_id`         int(4)       NULL     default '1',
    `uhits`            int(11)      NULL     default '0',
    `personalText`     tinytext     NULL,
    `gender`           tinyint(4)   NOT NULL default '0',
    `birthdate`        date         NULL     DEFAULT '1000-01-01',
    `location`         varchar(50)  NULL,
    `websitename`      varchar(50)  NULL,
    `websiteurl`       varchar(50)  NULL,
    `rank`             mediumint    NOT NULL default '0',
    `hideEmail`        tinyint(1)   NOT NULL default '1',
    `showOnline`       tinyint(1)   NOT NULL default '1',
    `displayAgeBirthdate` tinyint(1) NOT NULL default '1',
    `canSubscribe`     tinyint(1)   NOT NULL default '-1',
    `userListtime`     int(11)      NULL     default '-2',
    `thankyou`         int(11)      NULL     default '0',
    `ip`               varchar(125) NULL,
    `language`         text			NULL,
    `socials`          text			NULL,		
    PRIMARY KEY (userid),
    KEY `group_id` (group_id),
    KEY `posts` (posts),
    KEY `uhits` (uhits),
    KEY `banned` (banned),
    KEY `moderator` (moderator)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_users_banned`
(
    `id`             int(11)      NOT NULL auto_increment,
    `userid`         int(11)      NULL,
    `ip`             varchar(128) NULL,
    `blocked`        tinyint(4)   NOT NULL default '0',
    `expiration`     datetime     NULL     DEFAULT NULL,
    `created_by`     int(11)      NOT NULL,
    `created_time`   datetime     NOT NULL,
    `reason_private` text         NULL,
    `reason_public`  text         NULL,
    `modified_by`    int(11)      NULL,
    `modified_time`  datetime     NULL     DEFAULT NULL,
    `comments`       text         NULL,
    `params`         text         NULL,
    PRIMARY KEY (id),
    KEY `userid` (userid),
    KEY `ip` (ip),
    KEY `expiration` (expiration),
    KEY `created_time` (created_time)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_logs`
(
    `id`          int(11)     NOT NULL auto_increment,
    `type`        tinyint(4)  NULL,
    `user_id`     int(11)     NULL,
    `category_id` int(11)     NULL,
    `topic_id`    int(11)     NULL,
    `target_user` int(11)     NULL,
    `ip`          varchar(40) NULL,
    `time`        int(11)     NULL,
    `operation`   varchar(40) NULL,
    `data`        mediumtext  NULL,
    PRIMARY KEY (id),
    KEY `type` (type),
    KEY `category_id` (category_id),
    KEY `topic_id` (topic_id),
    KEY `target_user` (target_user),
    KEY `user_id` (user_id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_version`
(
    `id`          int(11)     NOT NULL auto_increment,
    `version`     varchar(20) NOT NULL,
    `versiondate` date        NOT NULL,
    `installdate` date        NOT NULL,
    `build`       varchar(20) NOT NULL,
    `versionname` varchar(40) NULL,
    `sampleData`  boolean     NOT NULL default 1,
    `state`       text        NOT NULL,
    PRIMARY KEY (id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__kunena_notifications_mailsqueue`
(
    `id`            int(11)    NOT NULL auto_increment,
    `subject`       tinytext   NOT NULL,
    `messageId`     int(11)    NOT NULL default '0',
    `url`           text       NOT NULL,
    `emailListJson` mediumtext NOT NULL,
    `categoryName`  text       NOT NULL,
    `once`          text       NOT NULL,
    `sentusers`     mediumtext NOT NULL,
    `send`          tinyint(4) NOT NULL default '0',
    PRIMARY KEY (`id`)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    DEFAULT COLLATE = utf8mb4_unicode_ci;

-- The mail templates of the forum (Users > Mail Templates): an upgrade added them, a new forum had none, so the option to use
-- the mail templates did nothing there.
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.subscription', 'com_kunena', '', 'COM_KUNENA_MAILTPL_NOTIFICATION_SUBJECT', 'COM_KUNENA_MAILTPL_NOTIFICATION_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#127DB3;font-size:18px">{HEADING}</h3><table style="width:100%;border-collapse:collapse;font-size:14px" cellpadding="6"><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_SUBJECT}</td><td><b>{SUBJECT}</b></td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_CATEGORY}</td><td>{CATEGORY}</td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_AUTHOR}</td><td>{AUTHOR}</td></tr></table>{MESSAGE}{MORE}<p style="margin:22px 0"><a href="{URL}" style="background:#0072C6;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:4px;display:inline-block">{LABEL_URL}</a></p><p style="font-size:12px;color:#999999;border-top:1px solid #eeeeee;padding-top:12px">{FOOTER}</p>{UNSUBSCRIBE}</div>', '', '{"tags":["sitename","boardtitle","heading","subject","topic","category","author","url","message","more","footer","unsubscribe","label_subject","label_category","label_author","label_url"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.moderator', 'com_kunena', '', 'COM_KUNENA_MAILTPL_NOTIFICATION_SUBJECT', 'COM_KUNENA_MAILTPL_NOTIFICATION_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#127DB3;font-size:18px">{HEADING}</h3><table style="width:100%;border-collapse:collapse;font-size:14px" cellpadding="6"><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_SUBJECT}</td><td><b>{SUBJECT}</b></td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_CATEGORY}</td><td>{CATEGORY}</td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_AUTHOR}</td><td>{AUTHOR}</td></tr></table>{MESSAGE}{MORE}<p style="margin:22px 0"><a href="{URL}" style="background:#0072C6;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:4px;display:inline-block">{LABEL_URL}</a></p><p style="font-size:12px;color:#999999;border-top:1px solid #eeeeee;padding-top:12px">{FOOTER}</p>{UNSUBSCRIBE}</div>', '', '{"tags":["sitename","boardtitle","heading","subject","topic","category","author","url","message","more","footer","unsubscribe","label_subject","label_category","label_author","label_url"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.mention', 'com_kunena', '', 'COM_KUNENA_MAILTPL_MENTION_SUBJECT', 'COM_KUNENA_MAILTPL_MENTION_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#6f42c1;font-size:18px">{LABEL_HEADING}</h3><p>{LABEL_TEXT}</p><p style="margin:22px 0"><a href="{URL}" style="background:#6f42c1;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:4px;display:inline-block">{LABEL_URL}</a></p></div>', '', '{"tags":["sitename","author","topic","url","label_heading","label_text","label_url"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.reportmessage', 'com_kunena', '', 'COM_KUNENA_MAILTPL_REPORT_SUBJECT', 'COM_KUNENA_MAILTPL_REPORT_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#c0392b;font-size:18px">{LABEL_HEADING}</h3><table style="width:100%;border-collapse:collapse;font-size:14px" cellpadding="6"><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_SENDER}</td><td>{SENDER}</td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_REASON}</td><td><b>{REASON}</b></td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_REPORT}</td><td>{REPORT}</td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_POSTER}</td><td>{POSTER}</td></tr><tr><td style="color:#888888;width:120px;vertical-align:top">{LABEL_SUBJECT}</td><td>{SUBJECT}</td></tr></table>{MESSAGE}<p style="margin:22px 0"><a href="{URL}" style="background:#c0392b;color:#ffffff;text-decoration:none;padding:10px 22px;border-radius:4px;display:inline-block">{LABEL_URL}</a></p></div>', '', '{"tags":["sitename","boardtitle","title","sender","reason","report","poster","subject","message","url","label_heading","label_sender","label_reason","label_report","label_poster","label_subject","label_url"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.digest', 'com_kunena', '', 'COM_KUNENA_MAILTPL_DIGEST_SUBJECT', 'COM_KUNENA_MAILTPL_DIGEST_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#127DB3;font-size:18px">{BOARDTITLE}</h3><p>{INTRO}</p>{POSTS}{MORE}<p style="font-size:12px;color:#999999;border-top:1px solid #eeeeee;padding-top:12px">{FOOTER}<br><a href="{URL}" style="color:#999999">{BOARDTITLE}</a></p></div>', '', '{"tags":["sitename","boardtitle","count","subject","intro","posts","more","footer","url"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.ban', 'com_kunena', '', 'COM_KUNENA_USER_BANNED_MAIL_TITLE', 'COM_KUNENA_MAILTPL_BAN_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#c0392b;font-size:18px">{LABEL_HEADING}</h3><p>{MESSAGE}</p><p style="font-size:12px;color:#999999;border-top:1px solid #eeeeee;padding-top:12px"><a href="{URL}" style="color:#999999">{BOARDTITLE}</a></p></div>', '', '{"tags":["sitename","boardtitle","name","message","url","label_heading"]}');
INSERT IGNORE INTO `#__mail_templates` (`template_id`, `extension`, `language`, `subject`, `body`, `htmlbody`, `attachments`, `params`)
VALUES ('com_kunena.unban', 'com_kunena', '', 'COM_KUNENA_USER_UNBANNED_MAIL_TITLE', 'COM_KUNENA_MAILTPL_BAN_BODY', '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#333333;line-height:1.5"><h3 style="margin:0 0 14px;color:#127DB3;font-size:18px">{LABEL_HEADING}</h3><p>{MESSAGE}</p><p style="font-size:12px;color:#999999;border-top:1px solid #eeeeee;padding-top:12px"><a href="{URL}" style="color:#999999">{BOARDTITLE}</a></p></div>', '', '{"tags":["sitename","boardtitle","name","message","url","label_heading"]}');
