<?php
// The general information at the top of each file
/**
* @version    1.0 Release for Joomla 2.5
* @package    Joomla
* @copyright  Copyright (C) 2005 - 2012 Open Source Matters, Inc. All rights reserved.
* @license    GNU General Public License, see LICENSE.php
*/
 
// No direct access allowed to this file
defined( '_JEXEC' ) or die;
 
// Import der JPlugin Klasse
jimport( 'joomla.plugin.plugin' );
// import panes
jimport('joomla.html.pane');

$lib = dirname(__FILE__) . '/helper/click_tt/clicktt.php';
include $lib;

//The Content plugin ttverein for showing tables and gameplan
class plgContenttt_verein  extends JPlugin
{
	public $DEBUG = false;
	protected $verband;
	protected $vereinsNr;
	protected $vereinsId;

	function __construct( &$subject, $config )
	{
		parent::__construct( $subject, $config );
	}     
	
	// onPrepareContent, meaning the plugin is rendered at the first stage in preparing content for output
	public function onContentPrepare($context, &$article, &$params, $limitstart=0 ) {

		// Define patterns
		$patterns = [
			'table' => '/{ttverein_table[^}]*}/',
			'formation' => '/{ttverein_formation[^}]*}/',
			'timeTable' => '/{ttverein_timeTable[^}]*}/',
			'matchNext' => '/{ttverein_matchNext[^}]*}/',
			'matchHomeNext' => '/{ttverein_matchHomeNext[^}]*}/',
		];
				
		// Quick check if any pattern exists
		$hasMatches = false;
		foreach ($patterns as $pattern) {
			if (preg_match($pattern, $article->text)) {
				$hasMatches = true;
				break;
			}
		}
		
		if (!$hasMatches) {
			return true;
		}
		
		//start with the standard regex
		$table_regex = "/{ttverein_table.*}/";
		$positions_regex="/{ttverein_formation.*}/";
		$timeTable_regex="/{ttverein_timeTable.*}/";
		$nextMatch_regex="/{ttverein_matchNext.*}/";
		$nextHomeMatch_regex="/{ttverein_matchHomeNext.*}/";
		
		preg_match_all( $table_regex, $article->text, $table_matches);
		preg_match_all($positions_regex, $article->text, $position_matches);
		preg_match_all($timeTable_regex, $article->text, $timeTable_matches);
		preg_match_all($nextMatch_regex, $article->text, $position_nextMatches);
		preg_match_all($nextHomeMatch_regex, $article->text, $position_nextHomeMatches);
		
		
		// no result so nothing to do
		if ( !count( $table_matches[0] ) && !count($position_matches[0]) && !count($timeTable_matches[0]) 
				&& !count($position_nextMatches[0]) && !count($position_nextHomeMatches[0])  ) {
			return true;
		}
		
		$this->verband = $this->params->def('Verband');
		$this->vereinsNr = $this->params->def('VereinsNummer');
		$this->vereinsId = $this->params->def('VereinsName');

		$clickTT = new ClickTT($this->verband, $this->vereinsNr, $this->vereinsId);
		//case table
		if($this->DEBUG) {
			echo "TabellenMatches: ".count($table_matches[0]);
			echo " SpielplanMatches: ".count($timeTable_matches[0]);
			echo " AufstellungMatches: ".count($position_matches[0]);
			echo " next matches: ".count($position_nextMatches[0]);
			echo " homematches: ".count($position_nextHomeMatches[0]);
			
			echo "<br/>";
			echo "<br/>";
		}

		// $testHTML = '<table class="table table-bordered"><tr><td>TEST</td></tr></table>';
		// $article->text = $testHTML . $article->text;
		// $article->text = preg_replace_callback(
		// 	$patterns['table'],
		// 	function($matches) use ($clickTT) {
		// 		return $this->replaceTable($matches[0], $clickTT);
		// 	},
		// 	$article->text
		// );
		if(count($table_matches[0])) {
			//get params
			$championship = $this->getParameter("champ", $table_matches[0][0]);
			if(empty($championship)){
				$championship = $this->params->get('champ');
			}
			$group = $this->getParameter('group', $table_matches[0][0]);
			$table = $clickTT->getTeamTable($championship, $group);
			$table =str_replace('<table>', '<table class="table table-bordered">', $table);
			//echo preg_replace($table_regex, $table, $article->text, 1);
			// echo "<br/> table: <br/>";
			// echo $table;
			$article->text = preg_replace($table_regex, $table, $article->text, 1);
		}
		// //case positions 
		if(count($position_matches[0])) {
			//get params
			$championship = $this->getParameter("champ", $position_matches[0][0]);
			$group = $this->getParameter('group', $position_matches[0][0]);
			$teamTable = $this->getParameter('id', $position_matches[0][0]);
			$pageState = $this->params->get('Runde');
			if(empty($championship)){
				$championship = $this->params->get('champ');
			}
			//get formation
			$table = $clickTT->getFormation($teamTable, $pageState, $championship, $group);
			$table =str_replace('<table class="result-set" cellspacing="0" border="0" cellpadding="0">', '<table class="table table-bordered">', $table);
			//show formation
			$article->text = preg_replace($positions_regex, $table, $article->text, 1);
		}
		//case gameplan
		if(count($timeTable_matches[0])) {
			//get params
			$championship = $this->getParameter("champ", $timeTable_matches[0][0]);
			$group = $this->getParameter('group', $timeTable_matches[0][0]);
			$teamTable = $this->getParameter('id', $timeTable_matches[0][0]);
			$pageState = $this->params->get('Runde');
			if(empty($championship)){
				$championship = $this->params->get('champ');
			}
			//get gameplan
			$table = $clickTT->getTimeTable($teamTable, $pageState, $championship, $group);
			$table =str_replace('<table class="result-set"', '<table class="table table-bordered"', $table);
			//show gameplan
			$article->text = preg_replace($timeTable_regex, $table, $article->text, 1);
		}

		//case gameplan
		if(count($position_nextMatches[0])) {
			
			//get params
			$club = $this->getParameter("club", $position_nextMatches[0][0]);
			$table = $clickTT->getNextMatches($club);
			//get gameplan
			$table =str_replace('<table class="result-set"', '<table class="table table-bordered"', $table);
			//show gameplan
			$article->text = preg_replace($nextMatch_regex, $table, $article->text, 1);
		}

		if(count($position_nextHomeMatches[0])) {
			//get params
			$club = $this->getParameter("club", $position_nextHomeMatches[0][0]);
			$table = $clickTT->getNextHomeMatches($club);
			
			//show gameplan
			$article->text = preg_replace($nextHomeMatch_regex, $table, $article->text, 1);
		}
	}

	private function replaceTable($match, $clickTT) {
		$championship = $this->getParameter("champ", $match);
		if (empty($championship)) {
			$championship = $this->params->get('champ');
		}
		$group = $this->getParameter('group', $match);
		
		$table = $clickTT->getTeamTable($championship, $group);
		$table = str_replace('<table>', '<table class="table table-bordered">', $table);
		
		return $table;
	}
	
	//this function gets the parameter for the given property in first argument in the given word (second parameter)
	public function getParameter($parameterName, $word) {
		$regex = "/".$parameterName.'=".*"'."/U";

		$matchCount = preg_match($regex, $word, $param);
		if($matchCount < 1){
			return '';
		}

		$matchCount =preg_match('/".*?"/', $param[0], $result);
		if($matchCount < 1){
			return '';
		}
		return str_replace('"', "",$result[0]);
	}
	
	
}


