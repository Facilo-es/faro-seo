<?php

namespace facilo\faro\Craft\jobs;

use craft\queue\BaseJob;
use facilo\faro\Plugin;

/** Works out the suggested fix for one new broken link, or for every one without it (F11). */
class SuggestJob extends BaseJob
{
    public int $siteId = 0;
    public string $uriHash = '';

    public function execute($queue): void
    {
        $notFound = Plugin::getInstance()->notFound;
        if ($this->uriHash !== '') {
            $notFound->suggest($this->siteId, $this->uriHash);
            return;
        }
        $rows = $notFound->withoutSuggestion()->all();
        foreach ($rows as $i => $row) {
            $this->setProgress($queue, $i / count($rows));
            $notFound->suggest((int)$row['siteId'], (string)$row['uriHash']);
        }
    }

    protected function defaultDescription(): ?string
    {
        return \Craft::t('faro-seo', 'Finding a fix for a broken link');
    }
}
