<?php

declare(strict_types=1);

namespace App\Paging\Tests\Unit;

use App\Paging\Entity\Page;
use App\Paging\Entity\PageRevision;
use App\Paging\Enum\PageKind;
use PHPUnit\Framework\TestCase;

final class PageRevisionIdentityTest extends TestCase
{
    public function testTitleChangeRefreshesChecksumWithoutChangingRevisionIdentity(): void
    {
        $page = new Page('legal', 'legal-notice', 'Legal Notice', PageKind::Policy, 'owner-1');
        $original = $this->revision($page, 'Terms v1');
        $renamed = $this->revision($page, 'Terms v1.1');

        self::assertSame(1, $original->getRevisionNumber());
        self::assertSame(64, strlen($original->getChecksum()));
        self::assertNotSame($original->getChecksum(), $renamed->getChecksum());

        $original->setTitle('Terms v1.1');

        self::assertSame('Terms v1.1', $original->getTitle());
        self::assertSame(1, $original->getRevisionNumber());
        self::assertSame($renamed->getChecksum(), $original->getChecksum());
        self::assertFalse($original->isLocked());

        $lockedAt = new \DateTimeImmutable('2026-09-15T12:30:00+00:00');
        $original->lock('editor-1', $lockedAt);
        self::assertTrue($original->isLocked());
        self::assertSame($lockedAt, $original->lockedAt());
        self::assertSame('editor-1', $original->lockedBy());
        self::assertSame($renamed->getChecksum(), $original->getChecksum());

        $original->unlock();
        self::assertFalse($original->isLocked());
        self::assertNull($original->lockedBy());
        self::assertSame($renamed->getChecksum(), $original->getChecksum());
        self::assertNull($page->getPublishedRevision());
    }

    public function testLockedRevisionRejectsADifferentTitleAndKeepsChecksum(): void
    {
        $page = new Page('legal', 'legal-notice', 'Legal Notice', PageKind::Policy, 'owner-1');
        $revision = $this->revision($page, 'Terms v1');
        $checksum = $revision->getChecksum();
        $lockedAt = new \DateTimeImmutable('2026-09-15T12:30:00+00:00');
        $revision->lock('editor-1', $lockedAt);

        $revision->setTitle('Terms v1');
        self::assertSame('Terms v1', $revision->getTitle());
        self::assertSame($checksum, $revision->getChecksum());

        try {
            $revision->setTitle('After');
            self::fail('Expected a locked revision to reject a different title.');
        } catch (\LogicException $exception) {
            self::assertSame('Cannot change the title of a locked page revision.', $exception->getMessage());
        }

        self::assertTrue($revision->isLocked());
        self::assertSame($lockedAt, $revision->lockedAt());
        self::assertSame('editor-1', $revision->lockedBy());
        self::assertSame('Terms v1', $revision->getTitle());
        self::assertSame(1, $revision->getRevisionNumber());
        self::assertSame($checksum, $revision->getChecksum());

        $revision->unlock();
        $revision->setTitle('After');
        self::assertSame('After', $revision->getTitle());
        self::assertNotSame($checksum, $revision->getChecksum());
        self::assertSame(1, $revision->getRevisionNumber());
        self::assertFalse($revision->isLocked());
    }

    private function revision(Page $page, string $title): PageRevision
    {
        return new PageRevision(
            $page,
            1,
            $title,
            '<p>Terms</p>',
            'Terms',
            '# Terms',
            ['blocks' => []],
            'initial',
            'author-1',
        );
    }
}
