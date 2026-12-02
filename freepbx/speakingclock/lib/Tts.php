<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 D-Modem Authors
//
// Tts.php - our voices as engines of FreePBX's Text To Speech Engines
// module: one row in its ttsengines table for each dmodem-tts-<synth>-<voice>
// link that make install (component tts) puts in the bin folders.

namespace FreePBX\modules\Speakingclock;

class Tts
{
	/* the links, and the prefix of the engine names that we add */
	const LINK_PREFIX = 'dmodem-tts-';
	const NAME_PREFIX = 'dmodem-';
	/* the length of ttsengines.name */
	const NAME_MAX = 50;

	/* where make install (component tts) puts the links (PREFIX/bin) */
	public static $dirs = ['/usr/local/bin', '/usr/bin'];

	/**
	 * Summary: find the dmodem-tts voice links in the given folders.
	 * Returns engine name => path, for example
	 * 'dmodem-mssam-mike' => '/usr/local/bin/dmodem-tts-mssam-mike'.
	 * The first folder that has a link for a voice wins. Links that do not
	 * go to a file are not used.
	 */
	public static function engines(?array $dirs = null)
	{
		$out = [];
		foreach ($dirs === null ? self::$dirs : $dirs as $dir) {
			$found = glob(rtrim($dir, '/') . '/' . self::LINK_PREFIX . '*');
			if (!is_array($found))
				continue;
			sort($found, SORT_STRING);
			foreach ($found as $path) {
				$name = self::name(basename($path));
				if ($name === null || isset($out[$name]) || !is_file($path))
					continue;
				$out[$name] = $path;
			}
		}
		ksort($out, SORT_STRING);
		return $out;
	}

	/**
	 * Summary: give the engine name for a link name, or null if the link
	 * name is not dmodem-tts-<synth>-<voice> or the engine name is too long.
	 */
	public static function name($link)
	{
		if (!preg_match('/^' . preg_quote(self::LINK_PREFIX, '/') .
				'((mssam|macintalk)-[a-z0-9][a-z0-9-]*)$/', $link, $m))
			return null;
		$name = self::NAME_PREFIX . $m[1];
		return strlen($name) <= self::NAME_MAX ? $name : null;
	}

	/**
	 * Summary: tell if the ttsengines table is in the database (the Text To
	 * Speech Engines module is installed).
	 */
	public static function haveTable($db)
	{
		if (!($db instanceof \PDO))
			return false;
		try {
			$db->query('SELECT name, path FROM ttsengines WHERE 1 = 0');
			return true;
		} catch (\PDOException $e) {
			return false;
		}
	}

	/**
	 * Summary: add a ttsengines row for each engine that has no row with
	 * its name, and set the path of our rows that have a different path.
	 * A row with the same name that another person added (its path is not
	 * a dmodem-tts link) is not changed. Returns the names that were added
	 * or changed. Does nothing if the table is not there.
	 */
	public static function register($db, array $engines)
	{
		if (!self::haveTable($db))
			return [];
		$have = [];
		foreach ($db->query('SELECT name, path FROM ttsengines') as $r)
			$have[$r['name']] = $r['path'];
		$add = $db->prepare('INSERT INTO ttsengines (name, path) VALUES (:name, :path)');
		$set = $db->prepare('UPDATE ttsengines SET path = :path WHERE name = :name');
		$done = [];
		foreach ($engines as $name => $path) {
			if (!isset($have[$name])) {
				$add->execute([':name' => $name, ':path' => $path]);
				$done[] = $name;
			} elseif ($have[$name] !== $path && self::ours($have[$name])) {
				$set->execute([':name' => $name, ':path' => $path]);
				$done[] = $name;
			}
		}
		return $done;
	}

	/**
	 * Summary: remove the ttsengines rows that we added: the name starts
	 * with dmodem- and the path is a dmodem-tts link. Returns the names
	 * that were removed. Does nothing if the table is not there.
	 */
	public static function unregister($db)
	{
		if (!self::haveTable($db))
			return [];
		$del = $db->prepare('DELETE FROM ttsengines WHERE name = :name');
		$done = [];
		foreach ($db->query('SELECT name, path FROM ttsengines') as $r) {
			if (strpos($r['name'], self::NAME_PREFIX) === 0 && self::ours($r['path'])) {
				$del->execute([':name' => $r['name']]);
				$done[] = $r['name'];
			}
		}
		return $done;
	}

	/**
	 * Summary: tell if a path is a dmodem-tts voice link (by its name).
	 */
	private static function ours($path)
	{
		return self::name(basename((string)$path)) !== null;
	}
}
