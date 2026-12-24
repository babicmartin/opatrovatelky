<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Layout\Search;

use App\Model\DTO\Search\BabysitterSearchRow;
use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Search\SearchType;
use App\Model\Query\Search\SearchQuery;
use App\Model\Service\Image\BabysitterPhotoFinder;
use Nette\Application\UI\Control;
use Nette\Security\User;
use Psr\Log\LoggerInterface;

class SearchControl extends Control
{
	private const array MOBILE_TYPE_ORDER = [
		SearchType::BABYSITTER,
		SearchType::FAMILY,
		SearchType::FAMILY_CONTACT,
		SearchType::PARTNER,
		SearchType::AGENCY,
	];

	private const int MOBILE_PREVIEW_LIMIT = 5;

	public function __construct(
		private readonly SearchQuery $searchQuery,
		private readonly BabysitterPhotoFinder $babysitterPhotoFinder,
		private readonly User $user,
		private readonly LoggerInterface $logger,
	) {
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/SearchControl.latte');
		$template->render();
	}

	public function handleSearch(?int $type = null, string $term = ''): void
	{
		$searchType = $this->resolveType($type);
		if (!$this->isTypeAllowed($searchType)) {
			$this->getPresenter()->error('Prístup zamietnutý', 403);
		}

		$term = trim($term);
		$rows = $this->searchQuery->find($searchType, $term);

		$this->logSearch('Search request.', $searchType, $term, count($rows));

		$template = $this->createTemplate();
		$template->setFile(__DIR__ . '/templates/SearchResults.latte');
		$template->type = $searchType;
		$template->rows = $rows;
		$template->imagePaths = $this->findImagePaths($rows);
		$template->heading = $this->getHeading($searchType);
		$template->tableTitle = $this->getTableTitle($searchType);

		ob_start();
		$template->render();
		$html = (string) ob_get_clean();

		$this->getPresenter()->sendJson(['html' => $html]);
	}

	/**
	 * Mobile search: without type searches all types at once (grouped sections), with type only that one.
	 */
	public function handleSearchMobile(string $term = '', ?int $type = null): void
	{
		$term = trim($term);
		$searchType = $type === null ? null : $this->resolveType($type);
		$types = $searchType === null ? $this->getAllowedTypes() : [$searchType];
		if ($types === [] || !$this->isTypeAllowed($types[0])) {
			$this->getPresenter()->error('Prístup zamietnutý', 403);
		}

		$sections = [];
		$counts = [];
		foreach ($types as $sectionType) {
			$rows = $this->searchQuery->find($sectionType, $term);
			$counts[$sectionType->value] = count($rows);
			$sections[] = [
				'type' => $sectionType,
				'label' => $this->getMobileLabel($sectionType),
				'rows' => $rows,
				'imagePaths' => $this->findImagePaths($rows),
				'count' => count($rows),
			];
		}

		$this->logSearch('Mobile search request.', $searchType, $term, array_sum($counts));

		$template = $this->createTemplate();
		$template->setFile(__DIR__ . '/templates/SearchResultsMobile.latte');
		$template->sections = $sections;
		$template->allMode = $searchType === null;
		$template->term = $term;
		$template->previewLimit = self::MOBILE_PREVIEW_LIMIT;

		ob_start();
		$template->render();
		$html = (string) ob_get_clean();

		$this->getPresenter()->sendJson(['html' => $html, 'counts' => $counts]);
	}

	/**
	 * The term is a name of a client, so only its length is logged. Not through Tracy, which adds the request URL.
	 */
	private function logSearch(string $message, ?SearchType $type, string $term, int $resultCount): void
	{
		$this->logger->info($message, [
			'type' => $type->value ?? 'all',
			'termLength' => mb_strlen($term),
			'results' => $resultCount,
		]);
	}

	/**
	 * Search types of the modules the signed-in user may open, in mobile display order.
	 * @return list<SearchType>
	 */
	private function getAllowedTypes(): array
	{
		return array_values(array_filter(self::MOBILE_TYPE_ORDER, $this->isTypeAllowed(...)));
	}

	private function isTypeAllowed(SearchType $type): bool
	{
		$resource = match ($type) {
			SearchType::BABYSITTER => Resource::BABYSITTER,
			SearchType::FAMILY, SearchType::FAMILY_CONTACT => Resource::FAMILY,
			SearchType::PARTNER => Resource::PARTNER,
			SearchType::AGENCY => Resource::AGENCY,
		};

		return $this->user->isLoggedIn() && $this->user->isAllowed($resource->value);
	}

	private function getMobileLabel(SearchType $type): string
	{
		return match ($type) {
			SearchType::BABYSITTER => 'Opatrovateľky',
			SearchType::FAMILY => 'Rodiny',
			SearchType::FAMILY_CONTACT => 'Kontaktné osoby',
			SearchType::PARTNER => 'Partneri',
			SearchType::AGENCY => 'Agentúry',
		};
	}

	/** Anything but a known number searches the families. */
	private function resolveType(?int $type): SearchType
	{
		return SearchType::tryFrom($type ?? SearchType::FAMILY->value) ?? SearchType::FAMILY;
	}

	/**
	 * @param array<object> $rows
	 * @return array<int, string> ID of the babysitter => path of the photo or of the placeholder
	 */
	private function findImagePaths(array $rows): array
	{
		$paths = [];
		foreach ($rows as $row) {
			if ($row instanceof BabysitterSearchRow) {
				$paths[$row->id] = $this->babysitterPhotoFinder->findOrPlaceholder($row->image);
			}
		}

		return $paths;
	}

	private function getHeading(SearchType $type): string
	{
		return match ($type) {
			SearchType::BABYSITTER => 'Výsledky vyhľadávania - opatrovateľky',
			SearchType::FAMILY => 'Výsledky vyhľadávania - rodiny',
			SearchType::PARTNER => 'Výsledky vyhľadávania - partneri',
			SearchType::AGENCY => 'Výsledky vyhľadávania - agentúry',
			SearchType::FAMILY_CONTACT => 'Výsledky vyhľadávania - kontaktné osoby rodiny',
		};
	}

	private function getTableTitle(SearchType $type): string
	{
		return match ($type) {
			SearchType::BABYSITTER => 'Zoznam opatrovateliek',
			SearchType::PARTNER => 'Zoznam partnerov',
			SearchType::AGENCY => 'Zoznam agentúr',
			SearchType::FAMILY, SearchType::FAMILY_CONTACT => 'Zoznam rodín',
		};
	}
}
