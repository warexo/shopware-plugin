<?php declare(strict_types=1);

namespace Warexo\Service;

use Shopware\Core\Content\Category\SalesChannel\AbstractCategoryRoute;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Navigation\NavigationPage;
use Shopware\Storefront\Page\Navigation\NavigationPageLoaderInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Class NavigationPageLoaderDecorator
 */
class NavigationPageLoaderDecorator implements NavigationPageLoaderInterface
{
    private NavigationPageLoaderInterface $decoratedService;

    private AbstractCategoryRoute $cmsPageRoute;

    private CanonicalUrlResolver $resolver;

    public function __construct(
        NavigationPageLoaderInterface $navigationPageLoader,
        AbstractCategoryRoute $cmsPageRoute,
        CanonicalUrlResolver $resolver
    ) {
        $this->decoratedService = $navigationPageLoader;
        $this->cmsPageRoute = $cmsPageRoute;
        $this->resolver = $resolver;
    }

    public function getDecorated(): NavigationPageLoaderInterface
    {
        return $this->decoratedService;
    }

    public function load(Request $request, SalesChannelContext $context): NavigationPage
    {
        $page = $this->decoratedService->load($request, $context);
        $navigationId = $request->attributes->get('navigationId') ?? $request->query->get('navigationId') ?? $request->request->get('navigationId') ?? $context->getSalesChannel()->getNavigationCategoryId();

        $category = $this->cmsPageRoute
            ->load($navigationId, $request, $context)
            ->getCategory();

        if ($page->getMetaInformation()) {
            $customFields = $category->getCustomFields();
            if ($this->isCanonicalCategory($customFields)) {
                $salesChannelId = isset($customFields['custom_warexo_canonical_saleschannel']) && $customFields['custom_warexo_canonical_saleschannel'] ? $customFields['custom_warexo_canonical_saleschannel'] : $context->getSalesChannel()->getId();
                $canonicalUrl = $this->resolver->resolve($salesChannelId, '/navigation/' . $customFields['custom_warexo_canonical_category'], $context->getContext(), $request->isSecure());
                if ($canonicalUrl !== null) {
                    $page->getMetaInformation()->setCanonical($canonicalUrl);
                }
            }
        }

        return $page;
    }

    private function isCanonicalCategory(?array $customFields): bool
    {
        return
            isset($customFields['custom_warexo_canonical_category'])
            && $customFields['custom_warexo_canonical_category']
            && (
                !isset($customFields['custom_warexo_canonical_mode'])
                || $customFields['custom_warexo_canonical_mode'] === 'category'
                || $customFields['custom_warexo_canonical_mode'] === ''
            );
    }
}
