<?php

namespace facilo\faro\Craft\widgets;

use Craft;
use craft\base\Widget;
use facilo\faro\Plugin;

/** Dashboard: the broken-links number, and in Pro the addresses with most hits (F11). */
class BrokenLinksWidget extends Widget
{
    public static function displayName(): string
    {
        return Craft::t('faro-seo', 'Broken links');
    }

    public static function icon(): ?string
    {
        return 'link-slash';
    }

    public static function isSelectable(): bool
    {
        return Craft::$app->getUser()->checkPermission('faro-seo:broken-links');
    }

    public function getBodyHtml(): ?string
    {
        if (!self::isSelectable()) {
            return null;
        }
        $plugin = Plugin::getInstance();
        $pro = $plugin->proActive();
        return Craft::$app->getView()->renderTemplate('faro-seo/_widget/broken-links', [
            'pro' => $pro,
            'rows' => $pro ? $plugin->notFound->counted(5) : [],
            'broken' => $plugin->notFound->summary(),
        ]);
    }
}
