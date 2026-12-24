<?php declare(strict_types=1);

namespace App\Model\Latte;

use App\Model\Utils\Validator\ColorValidator;
use Latte\Extension;

/**
 * Filter for a colour that comes from the profile of a user. It is printed into the pages of colleagues,
 * so a style attribute gets it only as {=$color|colorOrEmpty}, never as it is stored.
 */
final class ColorExtension extends Extension
{
	public function __construct(
		private readonly ColorValidator $colorValidator,
	) {
	}

	/**
	 * @return array<string, callable>
	 */
	public function getFilters(): array
	{
		return ['colorOrEmpty' => $this->colorValidator->colorOrEmpty(...)];
	}
}
