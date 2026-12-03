<?php

namespace Warexo\Subscriber;

use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaCollection;
use Shopware\Core\Content\Product\Aggregate\ProductMedia\ProductMediaEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\NotFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\PrefixFilter;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Warexo\Service\CanonicalUrlResolver;

class ProductPageLoadedSubscriber implements EventSubscriberInterface
{
    /**
     * @param EntityRepository<ProductMediaCollection> $productMediaRepository
     */
    public function __construct(
        private readonly CanonicalUrlResolver $resolver,
        private readonly EntityRepository $productMediaRepository
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductPageLoadedEvent::class => 'onProductPageLoaded',
        ];
    }

    public function onProductPageLoaded(ProductPageLoadedEvent $event)
    {
        $this->handleCanonicalSettings($event);
        $this->addDownloadableMedia($event);
    }

    private function handleCanonicalSettings(ProductPageLoadedEvent $event)
    {
        $context = $event->getContext();
        $page = $event->getPage();
        $product = $page->getProduct();
        $category = $product->getSeoCategory();

        if ($category) {
            $customFields = $category->getCustomFields();
            if ($this->isCanonicalProduct($customFields)) {
                $salesChannelId = isset($customFields['custom_warexo_canonical_saleschannel']) && $customFields['custom_warexo_canonical_saleschannel'] ? $customFields['custom_warexo_canonical_saleschannel'] : $event->getSalesChannelContext()->getSalesChannelId();
                if ($salesChannelId) {
                    $productId = $product->getParentId() ?: $product->getId();
                    $canonicalUrl = $this->resolver->resolve($salesChannelId, '/detail/' . $productId, $context, $event->getRequest()->isSecure());
                    if ($canonicalUrl !== null && $page->getMetaInformation()) {
                        $page->getMetaInformation()->setCanonical($canonicalUrl);
                    }
                }
            }
        }
    }

    private function addDownloadableMedia(ProductPageLoadedEvent $event)
    {
        $page = $event->getPage();
        $productId = $page->getProduct()->getId();
        $parentId = $page->getProduct()->getParentId();

        $criteria = new Criteria();
        $criteria->addAssociation('media');
        $criteria->addFilter(new OrFilter(
            [
                new EqualsFilter('productId', $productId),
                new EqualsFilter('productId', $parentId),
            ]
        ));
        $criteria->addFilter(
            new NotFilter(NotFilter::CONNECTION_AND, [
                new PrefixFilter('media.mimeType', 'image/'),
            ])
        );
        $medias = $this->productMediaRepository->search($criteria, $event->getContext())->getEntities();

        if (count($medias)) {
            $medias->sort(function (ProductMediaEntity $a, ProductMediaEntity $b) {
                return $a->getPosition() <=> $b->getPosition();
            });
            $page->addExtension('downloadableMedia', $medias);
        }
    }

    private function isCanonicalProduct(?array $customFields): bool
    {
        return
            isset($customFields['custom_warexo_canonical_category'])
            && $customFields['custom_warexo_canonical_category']
            && (
                !isset($customFields['custom_warexo_canonical_mode'])
                || $customFields['custom_warexo_canonical_mode'] === 'product'
                || $customFields['custom_warexo_canonical_mode'] === ''
            );
    }
}
