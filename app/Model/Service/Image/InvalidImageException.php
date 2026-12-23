<?php declare(strict_types=1);

namespace App\Model\Service\Image;

/**
 * The uploaded image was refused; the message is meant for the user.
 */
final class InvalidImageException extends \RuntimeException
{
}
