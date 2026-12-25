<?php
/**
 * File: Model.php
 * Core PDO model class with prepared statements, connection pooling and transactions.
 */
abstract class Model {

	private static $pdoPool = array();
	private static $transPdo = NULL;
	private static $transDepth = 0;

	private $conn = NULL;
	private $result = NULL;
	protected $table;
	protected $sql = '';
	private $options = array();
	private $selectOne = FALSE;
	private $bindSeq = 0;
	private $logFile;
	private $lastError = '';
	private $lastErrorCode = '';

	function __construct() {
		$this->logFile = APP_PATH . '/log/sql/' . date('Y-m-d') . '.log';
	}

	private function getAppConfigArray() {
		$configObj = Yaf\Application::app()->getConfig();
		// Yaf\Config\Ini 实现 ArrayAccess，会按当前运行 section 解析继承键（product -> common），优先直接按 ArrayAccess 读取
		if ($configObj instanceof \ArrayAccess) {
			$out = array();
			foreach (array('TYPE', 'Default', 'READ_HOST', 'READ_PORT', 'READ_USER', 'READ_PSWD', 'WRITE_HOST', 'WRITE_PORT', 'WRITE_USER', 'WRITE_PSWD', 'pconnect', 'trusted_proxies') as $k) {
				if (isset($configObj[$k])) {
					$v = $configObj[$k];
					if (is_scalar($v) || $v === null) {
						$out[$k] = $v;
					}
				}
			}
			return $out;
		}
		$config = $configObj;
		if (is_object($config) && method_exists($config, 'toArray')) {
			$config = $config->toArray();
		}
		if (is_array($config) && !isset($config['TYPE'])) {
			$merged = isset($config['common']) && is_array($config['common']) ? $config['common'] : array();
			foreach (array('product', 'product : common') as $secKey) {
				if (isset($config[$secKey]) && is_array($config[$secKey])) {
					$sec = $config[$secKey];
					if (isset($sec['common']) && is_array($sec['common'])) {
						$sec = array_merge($sec['common'], $sec);
						unset($sec['common']);
					}
					$merged = array_merge($merged, $sec);
				}
			}
			$merged = array_merge($merged, array_filter($config, 'is_scalar'));
			$config = $merged;
		}
		return is_array($config) ? $config : array();
	}

	/**
	 * Get PDO connection for READ/WRITE. Inside a transaction all queries share transPdo.
	 */
	private function connect($type = 'WRITE') {
		if (self::$transDepth > 0 && self::$transPdo instanceof PDO) {
			$this->conn = self::$transPdo;
			return self::$transPdo;
		}

		$config = $this->getAppConfigArray();
		$driver = isset($config['TYPE']) && $config['TYPE'] ? $config['TYPE'] : 'mysql';
		if ($type !== 'WRITE') {
			// 读连接缺省回落到写配置
			foreach (array('HOST', 'PORT', 'USER', 'PSWD') as $k) {
				$rk = 'READ_' . $k;
				$wk = 'WRITE_' . $k;
				if (!isset($config[$rk]) || $config[$rk] === '') {
					$config[$rk] = isset($config[$wk]) ? $config[$wk] : '';
				}
			}
		}
		$host = isset($config[$type . '_HOST']) ? $config[$type . '_HOST'] : '';
		$port = isset($config[$type . '_PORT']) && $config[$type . '_PORT'] ? (int)$config[$type . '_PORT'] : 3306;
		$user = isset($config[$type . '_USER']) ? $config[$type . '_USER'] : '';
		$pswd = isset($config[$type . '_PSWD']) ? $config[$type . '_PSWD'] : '';
		$db   = isset($config['Default']) ? $config['Default'] : '';
		$persistent = !empty($config['pconnect']);

		$options = array(
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_PERSISTENT => $persistent,
		);
		if ($driver === 'sqlite') {
			$dsn = 'sqlite:' . $db;
			$options[PDO::ATTR_EMULATE_PREPARES] = true;
			$options[PDO::ATTR_TIMEOUT] = 10;
		} else {
			$dsn = $driver . ':host=' . $host . ';port=' . $port . ';dbname=' . $db . ';charset=utf8mb4';
			$options[PDO::ATTR_EMULATE_PREPARES] = false;
			if ($driver === 'mysql' && defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
				$options[PDO::MYSQL_ATTR_INIT_COMMAND] = 'SET NAMES utf8mb4';
			}
		}

		$poolKey = md5($dsn . '|' . $user);
		if (!isset(self::$pdoPool[$poolKey])) {
			$pdo = new PDO($dsn, $user, $pswd, $options);
			if ($driver === 'mysql') {
				$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
			}
			self::$pdoPool[$poolKey] = $pdo;
		}
		$this->conn = self::$pdoPool[$poolKey];
		return $this->conn;
	}

	/**
	 * Public connection accessor for raw DDL / multi-statement maintenance.
	 */
	public function getPdo($type = 'WRITE') {
		return $this->connect($type);
	}

	private function newBindName() {
		return 'p' . ($this->bindSeq++);
	}

	private function quoteIdent($ident) {
		$ident = str_replace('`', '', (string)$ident);
		if (strpos($ident, '.') !== false) {
			$parts = explode('.', $ident);
			$out = array();
			foreach ($parts as $p) {
				$out[] = $p === '*' ? '*' : '`' . $p . '`';
			}
			return implode('.', $out);
		}
		return '`' . $ident . '`';
	}

	/**
	 * Replace positional ? placeholders with unique named placeholders and register params.
	 */
	private function bindPlaceholders($fragment, array $values) {
		$parts = explode('?', $fragment);
		if (count($parts) - 1 !== count($values)) {
			throw new \InvalidArgumentException('SQL placeholder count does not match bound values count.');
		}
		$sql = '';
		$total = count($values);
		for ($i = 0; $i < count($parts); $i++) {
			$sql .= $parts[$i];
			if ($i < $total) {
				$name = $this->newBindName();
				$sql .= ':' . $name;
				$this->options['params'][$name] = is_bool($values[$i]) ? (int)$values[$i] : $values[$i];
			}
		}
		return $sql;
	}

	final public function Field($field) {
		if (!$field) {
			return $this;
		}
		if (is_array($field)) {
			$out = array();
			foreach ($field as $val) {
				$val = (string)$val;
				if ($val === '') continue;
				// 纯字段名（含表别名、*）加反引号；带函数/AS 别名/逗号的表达式由开发者字面量给出
				if (preg_match('/^[a-zA-Z0-9_.`*\s]+$/', $val) && !preg_match('/\s+/', trim($val))) {
					$out[] = $this->quoteIdent($val);
				} else {
					$out[] = $val;
				}
			}
			$this->options['field'] = implode(', ', $out);
		} else {
			$this->options['field'] = (string)$field;
		}
		return $this;
	}

	final public function Between($key, $start, $end) {
		$str = $this->bindPlaceholders($this->quoteIdent($key) . ' BETWEEN ? AND ?', array($start, $end));
		if (isset($this->options['between'])) {
			$this->options['between'] .= ' AND (' . $str . ')';
		} else {
			$this->options['between'] = '(' . $str . ')';
		}
		return $this;
	}

	final public function ORR() {
		$this->options['or'] = TRUE;
		return $this;
	}

	/**
	 * Where supports:
	 *  1) Where(array('field' => val, ...))          (arrays => IN, null => IS NULL)
	 *  2) Where('field', '>=', val)                  (operators whitelisted)
	 *  3) Where('raw sql with ?', array(val1, val2)) (bound raw fragment, parenthesized)
	 *  4) Where('raw literal condition')             (developer literal only)
	 */
	final public function Where($where, $condition = '', $value = '') {
		$str = '';
		if (is_array($where)) {
			if (empty($where)) {
				return $this;
			}
			$clauses = array();
			foreach ($where as $key => $val) {
				$col = $this->quoteIdent($key);
				if (is_array($val)) {
					if (empty($val)) {
						$clauses[] = '1=0';
					} else {
						$marks = array();
						foreach ($val as $v) {
							$name = $this->newBindName();
							$marks[] = ':' . $name;
							$this->options['params'][$name] = is_bool($v) ? (int)$v : $v;
						}
						$clauses[] = $col . ' IN (' . implode(',', $marks) . ')';
					}
				} elseif ($val === NULL) {
					$clauses[] = $col . ' IS NULL';
				} else {
					$name = $this->newBindName();
					$clauses[] = $col . ' = :' . $name;
					$this->options['params'][$name] = is_bool($val) ? (int)$val : $val;
				}
			}
			$str = implode(' AND ', $clauses);
		} elseif (is_array($condition)) {
			$str = $this->bindPlaceholders((string)$where, $condition);
		} elseif ($condition !== '' && $condition !== NULL) {
			$col = $this->quoteIdent($where);
			$op = strtoupper(trim((string)$condition));
			$allowedOps = array('=', '!=', '<>', '>', '>=', '<', '<=', 'IN', 'NOT IN', 'LIKE', 'NOT LIKE', 'IS', 'IS NOT');
			if (!in_array($op, $allowedOps, true)) {
				throw new \InvalidArgumentException('Unsupported Where operator.');
			}
			if ($op === 'IN' || $op === 'NOT IN') {
				$vals = is_array($value) ? $value : explode(',', (string)$value);
				if (empty($vals)) {
					$str = $op === 'IN' ? '1=0' : '1=1';
				} else {
					$marks = array();
					foreach ($vals as $v) {
						$name = $this->newBindName();
						$marks[] = ':' . $name;
						$this->options['params'][$name] = $v;
					}
					$str = $col . ' ' . $op . ' (' . implode(',', $marks) . ')';
				}
			} elseif (($op === 'IS' || $op === 'IS NOT') && $value === NULL) {
				$str = $col . ' ' . $op . ' NULL';
			} else {
				if ($op === 'LIKE' || $op === 'NOT LIKE') {
					$value = '%' . $value . '%';
				}
				$name = $this->newBindName();
				$str = $col . ' ' . $op . ' :' . $name;
				$this->options['params'][$name] = $value;
			}
		} else {
			$str = (string)$where;
		}

		$str = trim($str);
		if ($str === '') {
			return $this;
		}
		// 每个条件片段都包裹括号，彻底避免多次 Where 拼接时的 AND/OR 优先级串扰
		$fragmentSql = '(' . $str . ')';

		if (isset($this->options['where']) && $this->options['where'] !== '') {
			$connector = !empty($this->options['or']) ? ' OR ' : ' AND ';
			$this->options['or'] = FALSE;
			$this->options['where'] .= $connector . $fragmentSql;
		} else {
			$this->options['where'] = $fragmentSql;
		}
		return $this;
	}

	final public function Order($order) {
		if (!$order) {
			return $this;
		}
		$items = array();
		if (is_array($order)) {
			foreach ($order as $key => $val) {
				$dir = strtoupper(trim((string)$val)) === 'DESC' ? 'DESC' : 'ASC';
				$items[] = $this->quoteIdent($key) . ' ' . $dir;
			}
		} else {
			foreach (explode(',', (string)$order) as $part) {
				$part = trim($part);
				if ($part === '') continue;
				if (preg_match('/^([a-zA-Z0-9_.`]+)(?:\s+(ASC|DESC))?$/i', $part, $m)) {
					$dir = isset($m[2]) && strtoupper($m[2]) === 'DESC' ? 'DESC' : 'ASC';
					$items[] = $this->quoteIdent($m[1]) . ' ' . $dir;
				}
			}
		}
		if (!empty($items)) {
			$str = implode(', ', $items);
			$this->options['order'] = isset($this->options['order']) ? $this->options['order'] . ', ' . $str : $str;
		}
		return $this;
	}

	final public function Limit($start, $size = '') {
		if ($size !== '' && $size !== NULL) {
			$s = max(0, (int)$start);
			$n = max(0, (int)$size);
			$this->options['limit'] = $s . ', ' . $n;
		} elseif (is_string($start) && strpos($start, ',') !== false) {
			$parts = explode(',', $start, 2);
			$s = max(0, (int)trim($parts[0]));
			$n = max(0, (int)trim($parts[1]));
			$this->options['limit'] = $s . ', ' . $n;
		} else {
			$this->options['limit'] = (string)max(0, (int)$start);
		}
		return $this;
	}

	/**
	 * Add FOR UPDATE row lock to SELECT (uses WRITE connection).
	 */
	final public function ForUpdate() {
		$this->options['forUpdate'] = TRUE;
		return $this;
	}

	private function _reset() {
		$this->options = array();
		$this->selectOne = FALSE;
		$this->bindSeq = 0;
	}

	private function whereAndBetweenSql() {
		$sql = '';
		if (isset($this->options['where']) && $this->options['where'] !== '') {
			$sql .= ' WHERE ' . $this->options['where'];
		}
		if (isset($this->options['between']) && $this->options['between'] !== '') {
			$sql .= (isset($this->options['where']) && $this->options['where'] !== '') ? ' AND ' : ' WHERE ';
			$sql .= $this->options['between'];
		}
		return $sql;
	}

	final protected function generateSQL() {
		$field = isset($this->options['field']) && $this->options['field'] !== '' ? $this->options['field'] : '*';
		$table = str_replace('`', '', (string)$this->table);
		$sql = 'SELECT ' . $field . ' FROM `' . $table . '`';
		$sql .= $this->whereAndBetweenSql();
		if (isset($this->options['order']) && $this->options['order'] !== '') {
			$sql .= ' ORDER BY ' . $this->options['order'];
		}
		if (isset($this->options['limit'])) {
			$sql .= ' LIMIT ' . $this->options['limit'];
		}
		return $sql;
	}

	private function logError($message, $sql = '') {
		$this->lastError = $message;
		$dir = dirname($this->logFile);
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		$ip = function_exists('getClientIP') ? getClientIP() : '';
		$line = date('Y-m-d H:i:s') . ' | ' . $ip . ' | ' . str_replace(array("\r", "\n"), ' ', (string)$message);
		if ($sql !== '') {
			$line .= ' | SQL: ' . str_replace(array("\r", "\n"), ' ', $sql);
		}
		@file_put_contents($this->logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
	}

	private function runPrepared(PDO $pdo, $sql, array $params = array(), $isSelect = true) {
		$this->lastError = '';
		$this->lastErrorCode = '';
		// 规范化参数键名（去除前导冒号），避免不同 PHP 版本对冒号键名的差异
		$cleanParams = array();
		$isList = array_keys($params) === range(0, count($params) - 1) && count($params) > 0;
		foreach ($params as $k => $v) {
			if (is_bool($v)) $v = (int)$v;
			if ($isList) {
				$cleanParams[] = $v;
			} else {
				$key = ltrim((string)$k, ':');
				$cleanParams[$key] = $v;
			}
		}
		if ($isList) {
			$cleanParams = array_values($cleanParams);
		}
		try {
			$stmt = $pdo->prepare($sql);
			$stmt->execute($cleanParams);
			return $stmt;
		} catch (\PDOException $e) {
			$this->lastError = $e->getMessage();
			$this->lastErrorCode = (string)$e->getCode();
			$this->logError($e->getMessage(), $sql);
			return FALSE;
		}
	}

	final public function Select() {
		$useWrite = !empty($this->options['forUpdate']);
		try {
			$pdo = $this->connect($useWrite ? 'WRITE' : 'READ');
		} catch (\Exception $e) {
			$this->_reset();
			$this->logError($e->getMessage());
			return FALSE;
		}
		$this->sql = $this->generateSQL();
		if ($useWrite && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
			$this->sql .= ' FOR UPDATE';
		}
		$params = isset($this->options['params']) ? $this->options['params'] : array();
		$isOne = $this->selectOne;
		$this->_reset();
		$stmt = $this->runPrepared($pdo, $this->sql, $params, true);
		if ($stmt === FALSE) {
			return FALSE;
		}
		$result = $stmt->fetchAll(PDO::FETCH_ASSOC);
		if ($isOne) {
			return !empty($result) ? $result[0] : array();
		}
		return is_array($result) ? $result : array();
	}

	final public function SelectOne() {
		$this->options['limit'] = 1;
		$this->selectOne = TRUE;
		return $this->Select();
	}

	final public function Insert($map = array()) {
		$this->_reset();
		if (!$map || !is_array($map)) {
			return FALSE;
		}
		$fields = $values = array();
		$params = array();
		$seq = 0;
		foreach ($map as $key => $value) {
			$fields[] = $this->quoteIdent($key);
			$name = 'i' . ($seq++);
			$values[] = ':' . $name;
			$params[$name] = is_bool($value) ? (int)$value : $value;
		}
		$table = str_replace('`', '', (string)$this->table);
		$sql = 'INSERT INTO `' . $table . '` (' . implode(',', $fields) . ') VALUES (' . implode(',', $values) . ')';
		$this->sql = $sql;
		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, $params, false);
		if ($stmt === FALSE) {
			return FALSE;
		}
		$this->conn = $pdo;
		return $pdo->lastInsertId();
	}

	public function MultiInsert($data) {
		$this->_reset();
		if (!is_array($data) || empty($data)) {
			return FALSE;
		}
		$columns = array_keys(reset($data));
		if (empty($columns)) {
			return FALSE;
		}
		$fieldSql = array();
		foreach ($columns as $c) {
			$fieldSql[] = $this->quoteIdent($c);
		}
		$rowsSql = array();
		$params = array();
		$seq = 0;
		foreach ($data as $item) {
			if (!is_array($item)) {
				return FALSE;
			}
			$marks = array();
			foreach ($columns as $col) {
				$name = 'm' . ($seq++);
				$marks[] = ':' . $name;
				$v = isset($item[$col]) ? $item[$col] : NULL;
				$params[$name] = is_bool($v) ? (int)$v : $v;
			}
			$rowsSql[] = '(' . implode(',', $marks) . ')';
		}
		$table = str_replace('`', '', (string)$this->table);
		$sql = 'INSERT INTO `' . $table . '` (' . implode(',', $fieldSql) . ') VALUES ' . implode(',', $rowsSql);
		$this->sql = $sql;
		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, $params, false);
		if ($stmt === FALSE) {
			return FALSE;
		}
		$this->conn = $pdo;
		return $pdo->lastInsertId();
	}

	final public function ReplaceInto($map) {
		$this->_reset();
		if (!$map || !is_array($map)) {
			return FALSE;
		}
		$fields = $values = array();
		$params = array();
		$seq = 0;
		foreach ($map as $key => $value) {
			$fields[] = $this->quoteIdent($key);
			$name = 'r' . ($seq++);
			$values[] = ':' . $name;
			$params[$name] = is_bool($value) ? (int)$value : $value;
		}
		$table = str_replace('`', '', (string)$this->table);
		$sql = 'REPLACE INTO `' . $table . '` (' . implode(',', $fields) . ') VALUES (' . implode(',', $values) . ')';
		$this->sql = $sql;
		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, $params, false);
		if ($stmt === FALSE) {
			return FALSE;
		}
		$this->conn = $pdo;
		return $pdo->lastInsertId();
	}

	/**
	 * Execute developer SQL with optional bound params (named or positional).
	 * SELECT-like statements return row arrays; write statements return affected row count (int) or FALSE on error.
	 */
	final public function Query($sql, $params = array()) {
		if (!$sql || !is_string($sql)) {
			$this->_reset();
			return FALSE;
		}
		$this->sql = $sql;
		$this->_reset();
		$trim = ltrim($sql);
		$isSelect = preg_match('/^(SELECT|WITH|SHOW|DESC|DESCRIBE|EXPLAIN)\b/i', $trim) === 1;
		try {
			$pdo = $this->connect($isSelect ? 'READ' : 'WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, is_array($params) ? $params : array(), $isSelect);
		if ($stmt === FALSE) {
			return FALSE;
		}
		return $isSelect ? $stmt->fetchAll(PDO::FETCH_ASSOC) : $stmt->rowCount();
	}

	/**
	 * Execute SQL migration file containing multiple statements separated by ";" at line end.
	 * Returns TRUE on success (or when error code is in $ignoreSqlStates), FALSE otherwise.
	 */
	public function ExecBatch($sql, $ignoreSqlStates = array('1050', '1060', '1061', '1091', '1062')) {
		if (!is_string($sql) || trim($sql) === '') {
			return TRUE;
		}
		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		// 去除注释行与空行后按分号切分（迁移文件均为简单 DDL/DML，不含存储过程）
		$lines = preg_split('/\r\n|\r|\n/', $sql);
		$clean = '';
		foreach ($lines as $line) {
			$t = ltrim($line);
			if ($t === '' || strpos($t, '--') === 0 || strpos($t, '#') === 0 || strpos($t, '/*') === 0) {
				continue;
			}
			$clean .= $line . "\n";
		}
		$statements = self::splitSqlStatements($clean);
		foreach ($statements as $stmtSql) {
			if ($stmtSql === '') continue;
			$this->sql = $stmtSql;
			$this->lastError = '';
			try {
				$pdo->exec($stmtSql);
			} catch (\PDOException $e) {
				$code = isset($e->errorInfo[1]) ? (string)$e->errorInfo[1] : (string)$e->getCode();
				if (in_array($code, $ignoreSqlStates, true) || in_array((string)$e->getCode(), $ignoreSqlStates, true)) {
					continue;
				}
				$this->lastError = $e->getMessage();
				$this->lastErrorCode = $code;
				$this->logError($e->getMessage(), $stmtSql);
				return FALSE;
			}
		}
		return TRUE;
	}

	public function SelectByID($field, $id) {
		$where = array(TB_PK => (int)$id);
		return $this->Field($field)->Where($where)->SelectOne();
	}

	public function UpdateByID($map, $id) {
		$where = array(TB_PK => (int)$id);
		return $this->Where($where)->UpdateOne($map);
	}

	public function DeleteByID($id) {
		if (!is_numeric($id)) {
			return FALSE;
		}
		$where = array(TB_PK => (int)$id);
		return $this->Where($where)->DeleteOne();
	}

	public function SelectFieldByID($field, $id) {
		$where = array(TB_PK => (int)$id);
		$data = $this->Field($field)->Where($where)->SelectOne();
		return is_array($data) && isset($data[$field]) ? $data[$field] : NULL;
	}

	public function getInsertID() {
		if ($this->conn instanceof PDO) {
			return $this->conn->lastInsertId();
		}
		return 0;
	}

	final public function Total() {
		$data = $this->Field('COUNT(*) AS `total`')->SelectOne();
		return is_array($data) && isset($data['total']) ? (int)$data['total'] : 0;
	}

	final public function Update($map, $self = FALSE) {
		if (empty($this->options['where']) && empty($this->options['between'])) {
			$this->_reset();
			return FALSE;
		}
		if (!is_array($map) || empty($map)) {
			$this->_reset();
			return FALSE;
		}

		$sets = array();
		$setParams = array();
		$seq = 0;
		foreach ($map as $key => $value) {
			$col = $this->quoteIdent($key);
			$name = 's' . ($seq++);
			if ($self && is_string($value) && preg_match('/^\s*`?([a-zA-Z_][a-zA-Z0-9_]*)`?\s*([+-])\s*([0-9]+(?:\.[0-9]+)?)\s*$/', $value, $m)) {
				$numVal = strpos($m[3], '.') !== false ? (float)$m[3] : (int)$m[3];
				$sets[] = $col . ' = `' . str_replace('`', '', $m[1]) . '` ' . $m[2] . ' :' . $name;
				$setParams[$name] = $numVal;
			} else {
				$sets[] = $col . ' = :' . $name;
				$setParams[$name] = is_bool($value) ? (int)$value : $value;
			}
		}

		$sql = 'UPDATE `' . str_replace('`', '', (string)$this->table) . '` SET ' . implode(', ', $sets);
		$sql .= $this->whereAndBetweenSql();
		if (isset($this->options['order'])) {
			$sql .= ' ORDER BY ' . $this->options['order'];
		}
		if (isset($this->options['limit'])) {
			$sql .= ' LIMIT ' . $this->options['limit'];
		}
		$params = isset($this->options['params']) ? array_merge($setParams, $this->options['params']) : $setParams;
		$this->sql = $sql;
		$this->_reset();

		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, $params, false);
		if ($stmt === FALSE) {
			return FALSE;
		}
		return (int)$stmt->rowCount();
	}

	public function UpdateOne($map, $self = FALSE) {
		$this->options['limit'] = 1;
		return $this->Update($map, $self);
	}

	final public function Delete() {
		if (empty($this->options['where']) && empty($this->options['between'])) {
			$this->_reset();
			return FALSE;
		}
		$sql = 'DELETE FROM `' . str_replace('`', '', (string)$this->table) . '`';
		$sql .= $this->whereAndBetweenSql();
		if (isset($this->options['order'])) {
			$sql .= ' ORDER BY ' . $this->options['order'];
		}
		if (isset($this->options['limit'])) {
			$sql .= ' LIMIT ' . $this->options['limit'];
		}
		$params = isset($this->options['params']) ? $this->options['params'] : array();
		$this->sql = $sql;
		$this->_reset();

		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		$stmt = $this->runPrepared($pdo, $sql, $params, false);
		if ($stmt === FALSE) {
			return FALSE;
		}
		return (int)$stmt->rowCount();
	}

	final public function DeleteOne() {
		$this->options['limit'] = 1;
		return $this->Delete();
	}

	/**
	 * Split SQL text into statements on semicolons outside quotes/backticks.
	 */
	public static function splitSqlStatements($sql) {
		$statements = array();
		$buf = '';
		$len = strlen($sql);
		$quote = '';
		for ($i = 0; $i < $len; $i++) {
			$ch = $sql[$i];
			if ($quote !== '') {
				$buf .= $ch;
				if ($ch === '\\' && $i + 1 < $len) {
					$buf .= $sql[$i + 1];
					$i++;
					continue;
				}
				if ($ch === $quote) {
					// 处理两个连续引号转义 '' / "" / ``
					if ($i + 1 < $len && $sql[$i + 1] === $quote) {
						$buf .= $sql[$i + 1];
						$i++;
					} else {
						$quote = '';
					}
				}
			} else {
				if ($ch === "'" || $ch === '"' || $ch === '`') {
					$quote = $ch;
					$buf .= $ch;
				} elseif ($ch === ';') {
					$stmt = trim($buf);
					if ($stmt !== '') {
						$statements[] = $stmt;
					}
					$buf = '';
				} else {
					$buf .= $ch;
				}
			}
		}
		$stmt = trim($buf);
		if ($stmt !== '') {
			$statements[] = $stmt;
		}
		return $statements;
	}

	/**
	 * Atomically write a JSON cache file with restricted permissions (temp + rename).
	 */
	protected function writeJsonCache($file, $data) {
		$json = json_encode($data, JSON_UNESCAPED_UNICODE);
		if ($json === false) return false;
		$tmp = $file . '.' . getmypid() . '.' . substr(bin2hex(random_bytes(4)), 0, 6) . '.tmp';
		if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
			return false;
		}
		@chmod($tmp, 0640);
		if (!@rename($tmp, $file)) {
			@unlink($tmp);
			return false;
		}
		return true;
	}

	public function getLastError() {
		return $this->lastError;
	}

	public function getLastErrorCode() {
		return $this->lastErrorCode;
	}

	// ********* Cross-model transaction support on shared WRITE connection ********* //

	public function beginTransaction() {
		try {
			$pdo = $this->connect('WRITE');
		} catch (\Exception $e) {
			$this->logError($e->getMessage());
			return FALSE;
		}
		if (self::$transDepth === 0) {
			try {
				$pdo->beginTransaction();
			} catch (\Exception $e) {
				$this->logError($e->getMessage());
				return FALSE;
			}
			self::$transPdo = $pdo;
		}
		self::$transDepth++;
		$this->conn = self::$transPdo;
		return TRUE;
	}

	public function commit() {
		if (self::$transDepth <= 0) {
			return FALSE;
		}
		self::$transDepth--;
		if (self::$transDepth === 0 && self::$transPdo instanceof PDO) {
			$ok = self::$transPdo->commit();
			self::$transPdo = NULL;
			return $ok;
		}
		return TRUE;
	}

	public function rollBack() {
		if (self::$transPdo instanceof PDO && self::$transPdo->inTransaction()) {
			self::$transPdo->rollBack();
		}
		self::$transDepth = 0;
		self::$transPdo = NULL;
		return TRUE;
	}
}
