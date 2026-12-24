<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

use App\Model\Enum\LabelOptionsTrait;

/**
 * Part of the application a change belongs to. The value is the `section` parameter of the change log address.
 */
enum ChangeLogSection: string
{
	use LabelOptionsTrait;

	case BABYSITTER = 'babysitter';
	case FAMILY = 'family';
	case TURNUS = 'turnus';
	case PROPOSAL = 'proposal';
	case TODO = 'todo';
	case MISSING_REGISTRY = 'missingRegistry';
	case PARTNER = 'partner';
	case AGENCY = 'agency';
	case USER = 'user';
	case SETTINGS = 'settings';

	public function label(): string
	{
		return match ($this) {
			self::BABYSITTER => 'Opatrovateľky / pracovníci',
			self::FAMILY => 'Rodiny',
			self::TURNUS => 'Evidencia / turnusy',
			self::PROPOSAL => 'Návrhy',
			self::TODO => 'Todo',
			self::MISSING_REGISTRY => 'Neprítomnosti',
			self::PARTNER => 'Partneri',
			self::AGENCY => 'Agentúry',
			self::USER => 'Používatelia',
			self::SETTINGS => 'Nastavenia',
		};
	}

	/**
	 * Contexts of the section as patterns for LIKE; `%` stands only at the end.
	 *
	 * @return non-empty-list<string>
	 */
	public function contextPatterns(): array
	{
		return match ($this) {
			self::BABYSITTER => ['babysitter.%', 'documents.babysitter'],
			self::FAMILY => ['family.%', 'documents.family'],
			self::TURNUS => ['turnus.%', 'documents.turnus'],
			self::PROPOSAL => ['proposal.%'],
			self::TODO => ['todo.%'],
			self::MISSING_REGISTRY => ['missingRegistry.%'],
			self::PARTNER => ['partner.%', 'documents.partner'],
			self::AGENCY => ['agency.%', 'documents.agency'],
			self::USER => ['user.%'],
			self::SETTINGS => ['country.%', 'translation.%'],
		};
	}

	public static function fromContext(string $context): ?self
	{
		foreach (self::cases() as $section) {
			foreach ($section->contextPatterns() as $pattern) {
				$matches = str_ends_with($pattern, '%')
					? str_starts_with($context, substr($pattern, 0, -1))
					: $context === $pattern;
				if ($matches) {
					return $section;
				}
			}
		}

		return null;
	}
}
