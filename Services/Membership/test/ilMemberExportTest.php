<?php
// fau: memberExport - test education export
declare(strict_types=1);

use ILIAS\DI\Container;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

class ilMemberExportTest extends TestCase
{
    private const EDUCATIONS = "EN:\nFirst, 'one'\nSecond; \"two\"";

    protected function setUp(): void
    {
        parent::setUp();

        $dic = new Container();
        $GLOBALS['DIC'] = $dic;

        $language = $this->createMock(ilLanguage::class);
        $language->method('txt')->willReturnCallback(static fn(string $key): string => $key);
        $dic['lng'] = $language;

        $statement = $this->createMock(ilDBStatement::class);
        $statement->method('fetchRow')->willReturn(false);
        $db = $this->createMock(ilDBInterface::class);
        $db->method('query')->willReturn($statement);
        $dic['ilDB'] = $db;

        $user = $this->createMock(FAU\User\Service::class);
        $user->expects($this->once())
            ->method('getEducationsAsText')
            ->with(17, 42)
            ->willReturn(self::EDUCATIONS);
        $tools = $this->createMock(FAU\Tools\Service::class);
        $tools->method('convert')->willReturn(new FAU\Tools\Convert($dic));
        $fau = $this->createMock(FAU\Service::class);
        $fau->method('user')->willReturn($user);
        $fau->method('tools')->willReturn($tools);
        $dic['fau'] = $fau;
    }
    public function testExcelPreservesAndWrapsEducationText(): void
    {
        $export = $this->createExport(ilMemberExport::EXPORT_EXCEL);
        $file = tempnam(sys_get_temp_dir(), 'member-export-');
        self::assertNotFalse($file);
        $xlsx = $file . '.xlsx';

        try {
            $export->setFilename($xlsx);
            $export->createExcel();
            $sheet = IOFactory::load($xlsx)->getActiveSheet();

            self::assertSame(self::EDUCATIONS, $sheet->getCell('B2')->getValue());
            self::assertTrue($sheet->getStyle('B2')->getAlignment()->getWrapText());
            self::assertSame('Example', $sheet->getCell('A2')->getValue());
            self::assertFalse($sheet->getStyle('A2')->getAlignment()->getWrapText());
        } finally {
            if (is_file($xlsx)) {
                unlink($xlsx);
            }
            unlink($file);
        }
    }

    public function testCsvKeepsExistingEducationConversion(): void
    {
        $export = $this->createExport(ilMemberExport::EXPORT_CSV);
        $export->createCSV();

        $rows = explode("\n", trim($export->getCSVString()));
        self::assertCount(2, $rows);
        self::assertSame(['Example', 'EN: / First  one / Second  two'], str_getcsv($rows[1]));
    }

    private function createExport(int $type): ilMemberExport
    {
        $export = new class extends ilMemberExport {
            public function __construct()
            {
                global $DIC;
                $this->lng = $DIC->language();
            }

            protected function getOrderedExportableFields(): array
            {
                return ['lastname', 'educations'];
            }
        };

        $settings = $this->createMock(ilUserFormSettings::class);
        $settings->method('enabled')->willReturn(false);
        foreach ([
            'export_type' => $type,
            'ref_id' => 42,
            'user_ids' => [17],
            'user_profile_data' => [17 => ['lastname' => 'Example']],
            'settings' => $settings
        ] as $name => $value) {
            (new ReflectionProperty(ilMemberExport::class, $name))->setValue($export, $value);
        }

        return $export;
    }
}
// fau.
