<?php

declare(strict_types=1);

namespace App\Services\Media;

/** Two fixed OOXML sheets. All non-numeric cells are literal inline strings. */
final class RankingWorkbook
{
    private const MAIN='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PACKAGE='http://schemas.openxmlformats.org/package/2006/relationships';

    public function write(string $file,array $results,array $metadata): void
    {
        if (!class_exists(\PharData::class)) { throw new \RuntimeException('Phar unavailable'); }
        $tmp=$file.'.zip';
        try {
            $zip=new \PharData($tmp);
            $zip['[Content_Types].xml']=<<<'XML'
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>
XML;
            $zip['_rels/.rels']=$this->relations([['officeDocument','xl/workbook.xml']]);
            $zip['xl/_rels/workbook.xml.rels']=$this->relations([['worksheet','worksheets/sheet1.xml'],
                ['worksheet','worksheets/sheet2.xml'],['styles','styles.xml']]);
            $zip['xl/workbook.xml']='<workbook xmlns="'.self::MAIN.'" xmlns:r="'.self::REL.'"><sheets>'
                .'<sheet name="ランキング" sheetId="1" r:id="rId1"/><sheet name="集計情報" sheetId="2" r:id="rId2"/></sheets></workbook>';
            $zip['xl/styles.xml']=<<<'XML'
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<fonts count="2"><font><sz val="11"/><name val="Yu Gothic"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Yu Gothic"/></font></fonts>
<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF162B49"/><bgColor indexed="64"/></patternFill></fill></fills>
<borders count="1"><border/></borders>
<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>
<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>
XML;
            $zip['xl/worksheets/sheet1.xml']=$this->sheet($results,[20,10,26,22,12,16,12,14,16,14,14,12,14,44],true);
            $zip['xl/worksheets/sheet2.xml']=$this->sheet($metadata,[48,90],false);
            unset($zip);
            if (!copy($tmp,$file)) { throw new \RuntimeException('XLSX copy failed'); }
        } finally {
            unset($zip);
            if (is_file($tmp)) { \Phar::unlinkArchive($tmp); }
        }
    }

    private function relations(array $links): string
    {
        $out='<Relationships xmlns="'.self::PACKAGE.'">';
        foreach ($links as $i=>[$type,$target]) {
            $out.='<Relationship Id="rId'.($i+1).'" Type="'.self::REL.'/'.$type.'" Target="'.$target.'"/>';
        }
        return $out.'</Relationships>';
    }

    private function sheet(array $rows,array $widths,bool $filter): string
    {
        if (count($rows)>1048576) { throw new \LengthException('Sheet row limit'); }
        $xml='<worksheet xmlns="'.self::MAIN.'"><sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>';
        foreach ($widths as $i=>$w) {
            $n=$i+1;
            $xml.='<col min="'.$n.'" max="'.$n.'" width="'.$w.'" customWidth="1"/>';
        }
        $xml.='</cols><sheetData>';
        foreach ($rows as $i=>$row) {
            $n=$i+1;
            $xml.='<row r="'.$n.'" ht="21" customHeight="1">';
            foreach ($row as $j=>$v) {
                $ref=chr(65+$j).$n;
                $xml.='<c r="'.$ref.'" s="'.($i===0?1:0).'"';
                if (is_int($v)) { $xml.=' t="n"><v>'.$v.'</v></c>'; continue; }
                $text=preg_replace('/_(?=x[0-9A-Fa-f]{4}_)/','_x005F_', (string)$v);
                $xml.=' t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($text,ENT_XML1|ENT_DISALLOWED|ENT_SUBSTITUTE,'UTF-8').'</t></is></c>';
            }
            $xml.='</row>';
        }
        return $xml.'</sheetData>'.($filter?'<autoFilter ref="A1:N'.count($rows).'"/>':'').'</worksheet>';
    }
}
