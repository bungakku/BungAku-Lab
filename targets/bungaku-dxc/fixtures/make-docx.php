<?php
/**
 * Writes a small, valid .docx that exercises the conversions BungAku-DXC documents: headings, bold/italic, bullet and numbered
 * lists (one nested), a table with a header row, and a quote.  php make-docx.php <output.docx> [plain]
 * With "plain" the file is a valid zip that is not a .docx at all (no word/document.xml): the error path.
 */
$out   = $argv[1] ?? 'sample.docx';
$plain = in_array( 'plain', $argv, true );
$W     = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
$p     = function ( $text, $style = '', $num = null ) {
	$ppr = '';
	if ( $style || $num ) {
		$ppr = '<w:pPr>' . ( $style ? "<w:pStyle w:val=\"$style\"/>" : '' ) . ( $num ? "<w:numPr><w:ilvl w:val=\"{$num[1]}\"/><w:numId w:val=\"{$num[0]}\"/></w:numPr>" : '' ) . '</w:pPr>';
	}
	return "<w:p>$ppr<w:r><w:t xml:space=\"preserve\">$text</w:t></w:r></w:p>";
};
$cell = function ( $text ) use ( $p ) {
	return '<w:tc><w:tcPr><w:tcW w:w="2000" w:type="dxa"/></w:tcPr>' . $p( $text ) . '</w:tc>';
};
$body  = $p( 'Lab Sample Heading', 'Heading1' );
$body .= '<w:p><w:r><w:t xml:space="preserve">Plain text with </w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>bold</w:t></w:r><w:r><w:t xml:space="preserve"> and </w:t></w:r><w:r><w:rPr><w:i/></w:rPr><w:t>italic</w:t></w:r><w:r><w:t>.</w:t></w:r></w:p>';
$body .= $p( 'Second heading', 'Heading2' );
$body .= $p( 'Bullet one', 'ListParagraph', array( 1, 0 ) ) . $p( 'Bullet nested', 'ListParagraph', array( 1, 1 ) ) . $p( 'Bullet two', 'ListParagraph', array( 1, 0 ) );
$body .= $p( 'Step one', 'ListParagraph', array( 2, 0 ) ) . $p( 'Step two', 'ListParagraph', array( 2, 0 ) );
$body .= '<w:tbl><w:tblPr><w:tblW w:w="4000" w:type="dxa"/></w:tblPr><w:tblGrid><w:gridCol w:w="2000"/><w:gridCol w:w="2000"/></w:tblGrid>'
	. '<w:tr><w:trPr><w:tblHeader/></w:trPr>' . $cell( 'Head A' ) . $cell( 'Head B' ) . '</w:tr>'
	. '<w:tr>' . $cell( 'Cell A1' ) . $cell( 'Cell B1' ) . '</w:tr></w:tbl>';
$body .= $p( 'A quoted line', 'Quote' );
$body .= '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr>';

$style = function ( $id, $name, $extra = '' ) {
	return "<w:style w:type=\"paragraph\" w:styleId=\"$id\"><w:name w:val=\"$name\"/><w:basedOn w:val=\"Normal\"/>$extra</w:style>";
};
$styles = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><w:styles $W><w:style w:type=\"paragraph\" w:default=\"1\" w:styleId=\"Normal\"><w:name w:val=\"Normal\"/></w:style>"
	. $style( 'Heading1', 'heading 1', '<w:pPr><w:outlineLvl w:val="0"/></w:pPr>' ) . $style( 'Heading2', 'heading 2', '<w:pPr><w:outlineLvl w:val="1"/></w:pPr>' )
	. $style( 'ListParagraph', 'List Paragraph' ) . $style( 'Quote', 'Quote' ) . '</w:styles>';
$lvl = function ( $i, $fmt, $text ) {
	return "<w:lvl w:ilvl=\"$i\"><w:start w:val=\"1\"/><w:numFmt w:val=\"$fmt\"/><w:lvlText w:val=\"$text\"/><w:lvlJc w:val=\"left\"/></w:lvl>";
};
$numbering = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><w:numbering $W>"
	. '<w:abstractNum w:abstractNumId="0">' . $lvl( 0, 'bullet', '•' ) . $lvl( 1, 'bullet', 'o' ) . '</w:abstractNum>'
	. '<w:abstractNum w:abstractNumId="1">' . $lvl( 0, 'decimal', '%1.' ) . $lvl( 1, 'decimal', '%2.' ) . '</w:abstractNum>'
	. '<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num></w:numbering>';
$R   = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
$za  = new ZipArchive();
$za->open( $out, ZipArchive::CREATE | ZipArchive::OVERWRITE );
if ( $plain ) {
	$za->addFromString( 'readme.txt', 'this is a zip, not a Word document' );
	$za->close();
	return;
}
$za->addFromString( '[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/></Types>' );
$za->addFromString( '_rels/.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$R/officeDocument\" Target=\"word/document.xml\"/></Relationships>" );
$za->addFromString( 'word/_rels/document.xml.rels', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"$R/styles\" Target=\"styles.xml\"/><Relationship Id=\"rId2\" Type=\"$R/numbering\" Target=\"numbering.xml\"/></Relationships>" );
$za->addFromString( 'word/document.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?><w:document $W><w:body>$body</w:body></w:document>" );
$za->addFromString( 'word/styles.xml', $styles );
$za->addFromString( 'word/numbering.xml', $numbering );
$za->close();
