<?php
namespace App\Services;

class Workbook
{
    public function download(string $name,array $rows)
    {
        $file=tempnam(sys_get_temp_dir(),'xlsx');
        $zip=new \ZipArchive();
        abort_unless($zip->open($file,\ZipArchive::OVERWRITE)===true,500);
        $ns='http://schemas.openxmlformats.org';
        $rel=$ns.'/officeDocument/2006/relationships';
        $sheet=$ns.'/spreadsheetml/2006/main';
        $mime='application/vnd.openxmlformats-officedocument.spreadsheetml';
        $zip->addFromString('[Content_Types].xml',"<Types xmlns='$ns/package/2006/content-types'>
          <Default Extension='rels' ContentType='application/vnd.openxmlformats-package.relationships+xml'/>
          <Override PartName='/xl/workbook.xml' ContentType='$mime.sheet.main+xml'/>
          <Override PartName='/xl/worksheets/sheet1.xml' ContentType='$mime.worksheet+xml'/></Types>");
        $link=fn($type,$target)=>"<Relationships xmlns='$ns/package/2006/relationships'>
          <Relationship Id='rId1' Type='$rel/$type' Target='$target'/></Relationships>";
        $zip->addFromString('_rels/.rels',$link('officeDocument','xl/workbook.xml'));
        $zip->addFromString('xl/_rels/workbook.xml.rels',$link('worksheet','worksheets/sheet1.xml'));
        $zip->addFromString('xl/workbook.xml',"<workbook xmlns='$sheet' xmlns:r='$rel'><sheets><sheet name='MathCenter' sheetId='1' r:id='rId1'/></sheets></workbook>");
        $xml="<worksheet xmlns='$sheet'><cols><col min='1' max='11' width='24' customWidth='1'/></cols><sheetData>";
        foreach ($rows as $i=>$row) {
            $xml.='<row r="'.($i+1).'">';
            foreach ($row as $j=>$value) {
                $ref=chr(65+$j).($i+1);
                $text=htmlspecialchars((string)$value,ENT_XML1|ENT_DISALLOWED|ENT_SUBSTITUTE,'UTF-8');
                $xml.=is_int($value)||is_float($value)?"<c r='$ref'><v>$value</v></c>":"<c r='$ref' t='inlineStr'><is><t xml:space='preserve'>$text</t></is></c>";
            }
            $xml.='</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml',$xml.'</sheetData></worksheet>');
        $zip->close();
        return response()->download($file,$name.'.xlsx',['Content-Type'=>$mime.'.sheet','Cache-Control'=>'private, no-store'])->deleteFileAfterSend();
    }
}