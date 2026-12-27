<?php

namespace facilo\faro\migrations;

use craft\db\Migration;
use craft\db\Query;
use facilo\faro\Plugin;

/**
 * 1.1.0 counts broken links in both editions, and needs to know since when.
 * Sites with Pro were counting already; switched-off sites stay off.
 */
class m261227_000000_counting_since extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Install::STATE)) {
            Install::createStateTable($this);
        }
        $plugin = Plugin::getInstance();
        if (!$plugin->getSettings()->log404s) {
            return true;
        }
        $first = $plugin->proActive() ? (new Query())->from(Install::NOT_FOUND)->min('[[firstSeen]]', $this->db) : null;
        $plugin->notFound->setCountingSince($first ? new \DateTime((string)$first, new \DateTimeZone('UTC')) : new \DateTime());
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Install::STATE);
        return true;
    }
}
