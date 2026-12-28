CREATE TABLE tt_content (
    tx_interesttest_relations text,
    tx_interesttest_children int(11) DEFAULT '0' NOT NULL,
    tx_interesttest_parent int(11) DEFAULT '0' NOT NULL,
    tx_interesttest_parent_table varchar(255) DEFAULT '' NOT NULL
);
