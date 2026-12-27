<?php

namespace facilo\faro\Craft;

use Craft;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Queue;
use craft\helpers\StringHelper;
use facilo\faro\Core\BotList;
use facilo\faro\Core\CountingPeriod;
use facilo\faro\Core\NotFoundPolicy;
use facilo\faro\Core\Paths;
use facilo\faro\Core\Redirect;
use facilo\faro\Core\Suggester;
use facilo\faro\Craft\jobs\SuggestJob;
use facilo\faro\migrations\Install;
use facilo\faro\Plugin;
use yii\base\Component;
use yii\db\IntegrityException;

/**
 * Broken links (F11). One row per address, no IP and no user agent. Both
 * editions count; the list and the fixes are Pro. Suggestions are worked out
 * in a queue job, never on the 404 itself.
 */
class NotFound extends Component
{
    private ?Broken $summary = null;

    public function record(string $uri, ?string $referrer): void
    {
        $plugin = Plugin::getInstance();
        if (!$plugin->getSettings()->log404s) {
            return;
        }
        $request = Craft::$app->getRequest();
        if ($request->getIsConsoleRequest() || $request->getIsCpRequest() || $request->getIsActionRequest()) {
            return;
        }
        $row = NotFoundPolicy::record($uri, $referrer);
        $siteId = (int)Craft::$app->getSites()->getCurrentSite()->id;
        $now = Db::prepareDateForDb(new \DateTime());
        try {
            $isNew = $this->save($siteId, $row, $now);
            // Only Pro shows fixes, so only Pro looks for them.
            if ($isNew && $plugin->proActive()) {
                Queue::push(new SuggestJob(['siteId' => $siteId, 'uriHash' => $row['uriHash']]), 2048);
            }
        } catch (\Throwable $e) {
            Craft::warning('Faro could not record a 404: ' . $e->getMessage(), 'faro-seo');
        }
    }

    /**
     * Adds the visit to its address, or saves a new one. True when it's new.
     * Plain SQL, because Craft's helpers load the table's schema first and
     * this runs while a visitor waits.
     *
     * @param array{uri: string, uriHash: string, referrer: ?string} $row
     */
    private function save(int $siteId, array $row, string $now): bool
    {
        $db = Craft::$app->getDb();
        $update = 'UPDATE ' . Install::NOT_FOUND . ' SET [[hits]] = [[hits]] + 1, [[lastSeen]] = :now, [[referrer]] = :referrer, [[dateUpdated]] = :now2'
            . ' WHERE [[siteId]] = :siteId AND [[uriHash]] = :uriHash';
        $params = [':now' => $now, ':now2' => $now, ':referrer' => $row['referrer'], ':siteId' => $siteId, ':uriHash' => $row['uriHash']];
        if ($db->createCommand($update, $params)->execute() > 0) {
            return false;
        }
        $new = [
            'siteId' => $siteId,
            'uri' => $row['uri'],
            'uriHash' => $row['uriHash'],
            'hits' => 1,
            'firstSeen' => $now,
            'lastSeen' => $now,
            'referrer' => $row['referrer'],
            'isBot' => BotList::isBot($row['uri'], Plugin::getInstance()->getSettings()->botPatterns),
            'status' => 'new',
            'dateCreated' => $now,
            'dateUpdated' => $now,
            'uid' => StringHelper::UUID(),
        ];
        $names = array_keys($new);
        $insert = 'INSERT INTO ' . Install::NOT_FOUND . ' ([[' . implode(']], [[', $names) . ']]) VALUES (:' . implode(', :', $names) . ')';
        try {
            $db->createCommand($insert, array_combine(array_map(fn($n) => ":$n", $names), array_values($new)))->execute();
            return true;
        } catch (IntegrityException) {
            // Another visit saved the same address a moment before.
            $db->createCommand($update, $params)->execute();
            return false;
        }
    }

    /** Fills in the suggested fix for one row. */
    public function suggest(int $siteId, string $uriHash): void
    {
        $row = (new Query())->from(Install::NOT_FOUND)->where(['siteId' => $siteId, 'uriHash' => $uriHash])->one();
        if (!$row || (bool)$row['isBot'] || $row['status'] !== 'new') {
            return;
        }
        $s = Suggester::fromSource((string)$row['uri'], $siteId, new CraftPorts());
        Db::update(Install::NOT_FOUND, [
            'suggestion' => $s['uri'] ?? null,
            'suggestionScore' => $s['confidence'] ?? 'none',
        ], ['id' => $row['id']]);
    }

    /** Rows counted before Pro have no fix yet: looks for them in one job. */
    public function queueMissingSuggestions(): void
    {
        if ($this->withoutSuggestion()->exists() && Craft::$app->getCache()->add('faro-suggest-missing', 1, 300)) {
            Queue::push(new SuggestJob(), 2048);
        }
    }

    public function withoutSuggestion(): Query
    {
        return (new Query())->select(['siteId', 'uriHash'])->from(Install::NOT_FOUND)
            ->where(['isBot' => false, 'status' => 'new', 'suggestion' => null, 'suggestionScore' => null]);
    }

    /**
     * How many different addresses visitors missed, for every screen that
     * shows the number. Kept for the request, so they all show the same one.
     */
    public function summary(): Broken
    {
        if ($this->summary !== null) {
            return $this->summary;
        }
        $on = Plugin::getInstance()->getSettings()->log404s;
        $period = new CountingPeriod($this->countingSince($on), new \DateTimeImmutable());
        return $this->summary = new Broken(
            $on,
            $on ? (int)$this->open()->andWhere($this->seenFrom($period->start()))->count() : 0,
            $period->isFullWeek(),
            $period->since,
            $period->start(),
        );
    }

    /** Starts the count again when the switch goes on, and forgets the date when it goes off. */
    public function switched(bool $on): void
    {
        $this->setCountingSince($on ? new \DateTime() : null);
    }

    public function setCountingSince(?\DateTimeInterface $since): void
    {
        $this->summary = null;
        if ($since === null) {
            Db::delete(Install::STATE, ['name' => 'countingSince']);
            return;
        }
        $value = Db::prepareDateForDb($since);
        Db::upsert(Install::STATE, ['name' => 'countingSince', 'value' => $value], ['value' => $value]);
    }

    /** The switch can also change in config/faro-seo.php, which tells nobody, so this puts the date right. */
    private function countingSince(bool $on): ?\DateTimeImmutable
    {
        $value = (new Query())->select('value')->from(Install::STATE)->where(['name' => 'countingSince'])->scalar();
        if (!$on) {
            if ($value) {
                $this->setCountingSince(null);
            }
            return null;
        }
        if ($value) {
            return new \DateTimeImmutable((string)$value, new \DateTimeZone('UTC'));
        }
        $now = new \DateTimeImmutable();
        $this->setCountingSince($now);
        return $now;
    }

    private function open(): Query
    {
        return (new Query())->from(Install::NOT_FOUND)->where(['isBot' => false, 'status' => 'new']);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function seenFrom(\DateTimeImmutable $start): array
    {
        return ['>=', 'lastSeen', (string)Db::prepareDateForDb($start)];
    }

    /** Bots' open rows, or the ones already fixed with a redirect. */
    public function rows(string $tab, int $limit = 500): array
    {
        $where = $tab === 'fixed' ? ['status' => 'handled'] : ['isBot' => true, 'status' => 'new'];
        return (new Query())->from(Install::NOT_FOUND)
            ->where($where)
            ->orderBy(['hits' => SORT_DESC, 'lastSeen' => SORT_DESC])
            ->limit($limit)->all();
    }

    /**
     * The addresses behind the number, most hits first.
     *
     * @return list<array<string, mixed>>
     */
    public function counted(int $limit = 500): array
    {
        $summary = $this->summary();
        return $summary->on ? $this->open()->andWhere($this->seenFrom($summary->start))
            ->orderBy(['hits' => SORT_DESC, 'lastSeen' => SORT_DESC])->limit($limit)->all() : [];
    }

    /**
     * Open addresses from before the period the number covers.
     *
     * @return list<array<string, mixed>>
     */
    public function earlier(int $limit = 500): array
    {
        $summary = $this->summary();
        return $this->open()->andWhere($summary->on ? ['not', $this->seenFrom($summary->start)] : [])
            ->orderBy(['hits' => SORT_DESC, 'lastSeen' => SORT_DESC])->limit($limit)->all();
    }

    /** Accept (or edit, then accept): a 301 from the broken address. Returns an error, or null. */
    public function accept(int $id, ?string $destination = null): ?string
    {
        $row = (new Query())->from(Install::NOT_FOUND)->where(['id' => $id])->one();
        if (!$row) {
            return Craft::t('faro-seo', 'That broken link is gone.');
        }
        $dest = trim((string)($destination ?? $row['suggestion'] ?? ''));
        if ($dest === '') {
            return Craft::t('faro-seo', 'Enter the address to send visitors to.');
        }
        if (!Paths::isAbsolute($dest)) {
            $dest = '/' . ltrim($dest, '/');
        }
        $res = Plugin::getInstance()->redirects->save(new Redirect((string)$row['uri'], $dest, Redirect::EXACT, 301, (int)$row['siteId']), '404');
        if (is_string($res)) {
            return $res;
        }
        // Keep where it went, for the Fixed tab.
        Db::update(Install::NOT_FOUND, ['status' => 'handled', 'suggestion' => $dest], ['id' => $id]);
        return null;
    }

    public function ignore(int $id): void
    {
        Db::update(Install::NOT_FOUND, ['status' => 'ignored'], ['id' => $id]);
    }

    /** Old rows out; at most 10,000, oldest unhandled first. Runs on Craft's garbage collection. */
    public function prune(): void
    {
        // Until the 1.1.0 migration has run there is no table for the date.
        $plugin = Plugin::getInstance();
        if (!Craft::$app->getPlugins()->isPluginUpdatePending($plugin)) {
            $this->countingSince($plugin->getSettings()->log404s);
        }
        $cutoff = NotFoundPolicy::cutoff(new \DateTimeImmutable());
        Db::delete(Install::NOT_FOUND, ['<', 'lastSeen', Db::prepareDateForDb($cutoff)]);
        $count = (int)(new Query())->from(Install::NOT_FOUND)->count();
        $over = NotFoundPolicy::overflow($count);
        if ($over > 0) {
            $ids = (new Query())->select('id')->from(Install::NOT_FOUND)
                ->orderBy([new \yii\db\Expression("CASE WHEN [[status]] = 'handled' THEN 1 ELSE 0 END"), 'lastSeen' => SORT_ASC])
                ->limit($over)->column();
            Db::delete(Install::NOT_FOUND, ['id' => $ids]);
        }
    }
}
