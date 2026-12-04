<?php

declare(strict_types=1);

namespace app\components;

use App\Domain\Catalog\Catalog;
use App\Domain\Pricing\CartCalculator;
use App\Domain\Pricing\PaymentSplitter;
use App\Domain\Pricing\Rules;
use App\Infrastructure\Config\JsonStoreLoader;
use App\Infrastructure\Config\Store;
use Yii;
use yii\base\Component;
use yii\base\InvalidConfigException;

final class StoreComponent extends Component
{
    public string $catalogPath = '@app/config/catalog.json';
    public string $rulesPath = '@app/config/rules.json';

    private ?Store $store = null;
    private ?CartCalculator $calculator = null;

    public function getStore(): Store
    {
        if ($this->store === null) {
            $catalogPath = Yii::getAlias($this->catalogPath);
            $rulesPath = Yii::getAlias($this->rulesPath);

            if (! is_string($catalogPath) || ! is_string($rulesPath)) {
                throw new InvalidConfigException('Catalog and rules paths must be valid aliases.');
            }

            $this->store = JsonStoreLoader::load($catalogPath, $rulesPath);
        }

        return $this->store;
    }

    public function getCatalog(): Catalog
    {
        return $this->getStore()->catalog;
    }

    public function getRules(): Rules
    {
        return $this->getStore()->rules;
    }

    public function getCalculator(): CartCalculator
    {
        if ($this->calculator === null) {
            $this->calculator = new CartCalculator(
                $this->getCatalog(),
                $this->getRules(),
                new PaymentSplitter(),
            );
        }

        return $this->calculator;
    }
}
