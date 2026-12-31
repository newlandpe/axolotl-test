<?php

declare(strict_types=1);

namespace Newlandpe\AxolotlTest\Cli;

/** Joins the reports of several server runs into one file. */
final class JUnitReport{

	private \DOMDocument $document;

	public function __construct(){
		$this->document = new \DOMDocument("1.0", "UTF-8");
		$this->document->appendChild($this->document->createElement("testsuites"));
	}

	public function add(string $file) : void{
		$report = new \DOMDocument();
		if(!is_file($file) || !$report->load($file) || $report->documentElement === null){
			return;
		}
		foreach($report->documentElement->childNodes as $suite){
			$this->document->documentElement?->appendChild($this->document->importNode($suite, true));
		}
	}

	public function write(string $file) : void{
		Paths::makeDirectory(dirname($file));
		$this->document->save($file);
	}
}
