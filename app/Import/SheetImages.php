<?php

namespace App\Import;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Pictures on the first sheet of an .xlsx file, which OpenSpout does not read. Covers pictures floating over
 * the cells, Excel's "Place in Cell", and the DISPIMG formula WPS Office uses for the same thing.
 */
class SheetImages
{
    private const MAX_XML_BYTES = 20 * 1024 * 1024;

    private const EMU_PER_POINT = 12700;

    private const DEFAULT_ROW_POINTS = 15.0;

    private ZipArchive $zip;

    public function __construct(private readonly string $path)
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The spreadsheet is not a readable zip archive.');
        }
    }

    /**
     * Put one picture into cells of the first sheet, sized to the cell and resized along with it.
     *
     * @param  list<array{row: int, column: int, width: float, height: float}>  $cells  Excel row number, zero-based column, cell size in points.
     */
    public static function insert(string $path, string $picture, array $cells): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The spreadsheet is not a readable zip archive.');
        }

        $margin = 3 * self::EMU_PER_POINT;
        $anchors = '';
        foreach ($cells as $index => $cell) {
            $row = $cell['row'] - 1;
            $right = (int) round($cell['width'] * self::EMU_PER_POINT) - $margin;
            $bottom = (int) round($cell['height'] * self::EMU_PER_POINT) - $margin;
            $id = $index + 2;
            $anchors .= '<xdr:twoCellAnchor editAs="twoCell">'
                ."<xdr:from><xdr:col>{$cell['column']}</xdr:col><xdr:colOff>{$margin}</xdr:colOff><xdr:row>{$row}</xdr:row><xdr:rowOff>{$margin}</xdr:rowOff></xdr:from>"
                ."<xdr:to><xdr:col>{$cell['column']}</xdr:col><xdr:colOff>{$right}</xdr:colOff><xdr:row>{$row}</xdr:row><xdr:rowOff>{$bottom}</xdr:rowOff></xdr:to>"
                ."<xdr:pic><xdr:nvPicPr><xdr:cNvPr id=\"{$id}\" name=\"Picture {$id}\"/><xdr:cNvPicPr><a:picLocks noChangeAspect=\"1\"/></xdr:cNvPicPr></xdr:nvPicPr>"
                .'<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                .'<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.($right - $margin).'" cy="'.($bottom - $margin).'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:twoCellAnchor>';
        }

        $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $relation = fn (string $id, string $type, string $target): string => "<Relationship Id=\"{$id}\" Type=\"{$office}/{$type}\" Target=\"{$target}\"/>";
        $empty = $header.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>';
        $sheet = 'xl/worksheets/sheet1.xml';
        $links = 'xl/worksheets/_rels/sheet1.xml.rels';
        // The writer always links a comments part, which has to stay and has to come after the drawing.
        $add = function (string $xml, string $pattern, string $addition): string {
            $result = preg_replace($pattern, $addition.'$0', $xml, 1, $count);

            return $count === 1 ? $result : throw new RuntimeException('Unexpected spreadsheet structure.');
        };

        $zip->addFile($picture, 'xl/media/image1.png');
        $zip->addFromString('xl/drawings/drawing1.xml', $header.'<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"'
            ." xmlns:a=\"http://schemas.openxmlformats.org/drawingml/2006/main\" xmlns:r=\"{$office}\">{$anchors}</xdr:wsDr>");
        $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $add($empty, '~</Relationships>~', $relation('rId1', 'image', '../media/image1.png')));
        $zip->addFromString($links, $add($zip->getFromName($links) ?: $empty, '~</Relationships>~', $relation('rIdPictures', 'drawing', '../drawings/drawing1.xml')));
        $zip->addFromString($sheet, $add($zip->getFromName($sheet), '~<legacyDrawing\b|</worksheet>~', "<drawing xmlns:r=\"{$office}\" r:id=\"rIdPictures\"/>"));
        $zip->addFromString('[Content_Types].xml', $add($zip->getFromName('[Content_Types].xml'), '~</Types>~', '<Default Extension="png" ContentType="image/png"/>'
            .'<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'));
        if (! $zip->close()) {
            throw new RuntimeException('Unable to add pictures to the spreadsheet.');
        }
    }

    /** @return array<int, list<array{column: int, entry: string}>> Keyed by Excel row number, pictures from left to right. */
    public function byRow(): array
    {
        $sheet = $this->firstSheet();
        if ($sheet === null) {
            return [];
        }

        [$cells, $heights, $defaultHeight] = $this->scan($sheet);
        $images = [];

        foreach ($cells as $cell) {
            $entry = $cell['vm'] > 0 ? $this->cellPictures()[$cell['vm']] ?? null : $this->wpsPictures()[$cell['wps']] ?? null;
            if ($entry !== null) {
                $images[$cell['row']][] = ['column' => $cell['column'], 'offset' => 0, 'entry' => $entry];
            }
        }
        foreach ($this->floatingPictures($sheet, $heights, $defaultHeight) as $row => $pictures) {
            $images[$row] = [...($images[$row] ?? []), ...$pictures];
        }

        return array_map(function (array $pictures): array {
            usort($pictures, fn (array $a, array $b): int => [$a['column'], $a['offset']] <=> [$b['column'], $b['offset']]);

            return array_map(fn (array $picture): array => ['column' => $picture['column'], 'entry' => $picture['entry']], $pictures);
        }, $images);
    }

    /** Uncompressed size, read without unpacking the picture. */
    public function size(string $entry): int
    {
        return $this->zip->statName($entry)['size'] ?? 0;
    }

    public function contents(string $entry): string
    {
        $contents = $this->zip->getFromName($entry);

        return $contents === false ? throw new RuntimeException("Unable to read {$entry}.") : $contents;
    }

    private function firstSheet(): ?string
    {
        $id = $this->xml('xl/workbook.xml')?->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);

        return $id instanceof DOMElement ? $this->relations('xl/workbook.xml')[$this->relationId($id)] ?? null : null;
    }

    /**
     * Cells holding a picture, plus the row heights needed to place floating pictures.
     *
     * @return array{list<array{row: int, column: int, vm: int, wps: string}>, array<int, float>, float}
     */
    private function scan(string $sheet): array
    {
        $cells = [];
        $heights = [];
        $defaultHeight = self::DEFAULT_ROW_POINTS;
        $row = $column = 0;
        $reader = XMLReader::open('zip://'.$this->path.'#'.$sheet, null, LIBXML_NONET);
        if (! $reader instanceof XMLReader) {
            throw new RuntimeException('Unable to read the worksheet.');
        }

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            if ($reader->localName === 'sheetFormatPr') {
                $defaultHeight = (float) ($reader->getAttribute('defaultRowHeight') ?: $defaultHeight);
            } elseif ($reader->localName === 'row') {
                $row = (int) ($reader->getAttribute('r') ?: $row + 1);
                $column = -1;
                if ($reader->getAttribute('hidden') === '1') {
                    $heights[$row] = 0.0;
                } elseif ($reader->getAttribute('ht') !== null) {
                    $heights[$row] = (float) $reader->getAttribute('ht');
                }
            } elseif ($reader->localName === 'c') {
                $column = $this->columnIndex((string) $reader->getAttribute('r')) ?? $column + 1;
                if (($vm = (int) $reader->getAttribute('vm')) > 0) {
                    $cells[] = ['row' => $row, 'column' => $column, 'vm' => $vm, 'wps' => ''];
                }
            } elseif ($reader->localName === 'f' && preg_match('/DISPIMG\(\s*"([^"]+)"/i', $reader->readString(), $match)) {
                $cells[] = ['row' => $row, 'column' => $column, 'vm' => 0, 'wps' => $match[1]];
            }
        }
        $reader->close();

        return [$cells, $heights, $defaultHeight];
    }

    /**
     * A picture belongs to the row under its middle: people rarely line up the top edge exactly.
     * One taller than its row keeps its original size and hangs over the rows below, so only the first
     * row's worth of it counts.
     *
     * @param  array<int, float>  $heights
     * @return array<int, list<array{column: int, offset: int, entry: string}>>
     */
    private function floatingPictures(string $sheet, array $heights, float $defaultHeight): array
    {
        $images = [];
        $height = fn (int $row): int => (int) round(($heights[$row] ?? $defaultHeight) * self::EMU_PER_POINT);

        $drawing = $this->xml($sheet)?->query('/*/*[local-name()="drawing"]')->item(0);
        $entry = $drawing instanceof DOMElement ? $this->relations($sheet)[$this->relationId($drawing)] ?? null : null;
        if ($entry === null || ($xml = $this->xml($entry)) === null) {
            return [];
        }
        $relations = $this->relations($entry);

        foreach ($xml->query('/*/*[local-name()="twoCellAnchor" or local-name()="oneCellAnchor"]') as $anchor) {
            $number = fn (string $path): int => (int) $xml->evaluate("string({$path})", $anchor);
            $row = $number('*[local-name()="from"]/*[local-name()="row"]') + 1;
            $top = $number('*[local-name()="from"]/*[local-name()="rowOff"]');

            if ($anchor->localName === 'twoCellAnchor') {
                $lastRow = $number('*[local-name()="to"]/*[local-name()="row"]') + 1;
                $bottom = $number('*[local-name()="to"]/*[local-name()="rowOff"]');
                for ($above = $row; $above < $lastRow; $above++) {
                    $bottom += $height($above);
                }
            } else {
                $bottom = $top + $number('*[local-name()="ext"]/@cy');
            }

            for ($middle = $top + intdiv(min($bottom - $top, $height($row)), 2); $middle > $height($row) && $row < 1_048_576; $row++) {
                $middle -= $height($row);
            }

            foreach ($xml->query('.//*[local-name()="blip"]', $anchor) as $blip) {
                if (($image = $relations[$this->relationId($blip, 'embed')] ?? null) !== null) {
                    $images[$row][] = [
                        'column' => $number('*[local-name()="from"]/*[local-name()="col"]'),
                        'offset' => $number('*[local-name()="from"]/*[local-name()="colOff"]'),
                        'entry' => $image,
                    ];
                }
            }
        }

        return $images;
    }

    /**
     * "Place in Cell" chain: the cell's vm number → metadata.xml → rich value → relation → picture.
     *
     * @return array<int, string> Keyed by the vm number.
     */
    private function cellPictures(): array
    {
        return $this->cellPictures ??= $this->readCellPictures();
    }

    /** @var array<int, string>|null */
    private ?array $cellPictures = null;

    /** @return array<int, string> */
    private function readCellPictures(): array
    {
        $metadata = $this->xml('xl/metadata.xml');
        $values = $this->xml('xl/richData/rdrichvalue.xml');
        $structures = $this->xml('xl/richData/rdrichvaluestructure.xml');
        $links = $this->xml('xl/richData/richValueRel.xml');
        if ($metadata === null || $values === null || $structures === null || $links === null) {
            return [];
        }

        // Position of the picture number among the values of each structure.
        $positions = [];
        foreach ($structures->query('/*/*[local-name()="s"]') as $index => $structure) {
            foreach ($structures->query('*[local-name()="k"]', $structure) as $position => $key) {
                if ($key->getAttribute('n') === '_rvRel:LocalImageIdentifier') {
                    $positions[$index] = $position;
                }
            }
        }

        $relations = $this->relations('xl/richData/richValueRel.xml');
        $entries = [];
        foreach ($links->query('/*/*[local-name()="rel"]') as $link) {
            $entries[] = $relations[$this->relationId($link)] ?? null;
        }

        $byValue = [];
        foreach ($values->query('/*/*[local-name()="rv"]') as $index => $value) {
            $position = $positions[(int) $value->getAttribute('s')] ?? null;
            $number = $position === null ? null : $values->query('*[local-name()="v"]', $value)->item($position)?->textContent;
            $byValue[$index] = $number === null ? null : $entries[(int) $number] ?? null;
        }

        $richValues = [];
        foreach ($metadata->query('//*[local-name()="futureMetadata"][@name="XLRICHVALUE"]/*[local-name()="bk"]') as $block) {
            $richValues[] = (int) $metadata->evaluate('string(.//*[local-name()="rvb"]/@i)', $block);
        }

        $pictures = [];
        foreach ($metadata->query('//*[local-name()="valueMetadata"]/*[local-name()="bk"]') as $index => $block) {
            foreach ($metadata->query('*[local-name()="rc"]', $block) as $record) {
                $type = $metadata->query('//*[local-name()="metadataTypes"]/*[local-name()="metadataType"]')->item((int) $record->getAttribute('t') - 1);
                if (! $type instanceof DOMElement || $type->getAttribute('name') !== 'XLRICHVALUE') {
                    continue;
                }
                $entry = $byValue[$richValues[(int) $record->getAttribute('v')] ?? -1] ?? null;
                if ($entry !== null) {
                    $pictures[$index + 1] = $entry;
                }
            }
        }

        return $pictures;
    }

    /** @var array<string, string>|null */
    private ?array $wpsPictures = null;

    /** @return array<string, string> Keyed by the id inside DISPIMG("…"). */
    private function wpsPictures(): array
    {
        if ($this->wpsPictures !== null) {
            return $this->wpsPictures;
        }

        $this->wpsPictures = [];
        $xml = $this->xml('xl/cellimages.xml');
        $relations = $this->relations('xl/cellimages.xml');
        foreach ($xml?->query('//*[local-name()="pic"]') ?? [] as $picture) {
            $blip = $xml->query('.//*[local-name()="blip"]', $picture)->item(0);
            $entry = $blip instanceof DOMElement ? $relations[$this->relationId($blip, 'embed')] ?? null : null;
            if ($entry !== null) {
                $this->wpsPictures[$xml->evaluate('string(.//*[local-name()="cNvPr"]/@name)', $picture)] = $entry;
            }
        }

        return $this->wpsPictures;
    }

    /** @return array<string, string> Relation id => zip entry. */
    private function relations(string $entry): array
    {
        $relations = [];
        $directory = dirname($entry);
        foreach ($this->xml($directory.'/_rels/'.basename($entry).'.rels')?->query('/*/*[local-name()="Relationship"]') ?? [] as $relation) {
            if ($relation->getAttribute('TargetMode') === 'External') {
                continue;
            }
            $target = $relation->getAttribute('Target');
            $parts = [];
            foreach (explode('/', str_starts_with($target, '/') ? $target : $directory.'/'.$target) as $part) {
                if ($part === '..') {
                    array_pop($parts);
                } elseif ($part !== '' && $part !== '.') {
                    $parts[] = $part;
                }
            }
            $target = implode('/', $parts);
            if ($this->zip->locateName($target) !== false) {
                $relations[$relation->getAttribute('Id')] = $target;
            }
        }

        return $relations;
    }

    private function relationId(DOMElement $element, string $name = 'id'): string
    {
        foreach ($element->attributes as $attribute) {
            if ($attribute->localName === $name && str_ends_with((string) $attribute->namespaceURI, '/relationships')) {
                return $attribute->value;
            }
        }

        return '';
    }

    private function xml(string $entry): ?DOMXPath
    {
        $size = $this->size($entry);
        if ($size === 0) {
            return null;
        }
        if ($size > self::MAX_XML_BYTES) {
            throw new RuntimeException("{$entry} is too large.");
        }

        $document = new DOMDocument;
        if (! @$document->loadXML($this->contents($entry), LIBXML_NONET)) {
            throw new RuntimeException("{$entry} is not valid XML.");
        }

        return new DOMXPath($document);
    }

    private function columnIndex(string $reference): ?int
    {
        if (! preg_match('/^[A-Z]{1,3}/', $reference, $match)) {
            return null;
        }

        return array_reduce(str_split($match[0]), fn (int $index, string $letter): int => $index * 26 + ord($letter) - 64, 0) - 1;
    }
}
