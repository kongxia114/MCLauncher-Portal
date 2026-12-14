<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 轻量输入校验器。
 * 用法：
 *   $v = new Validator($_POST);
 *   $v->required('username','用户名')->min('username',3,'用户名');
 *   if ($v->fails()) { ... }
 */
class Validator
{
    private array $errors = [];
    private array $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function get(string $field, $default = '')
    {
        return $this->data[$field] ?? $default;
    }

    public function required(string $field, string $label): self
    {
        $val = $this->get($field);
        if ($val === '' || $val === null) {
            $this->addError($field, "{$label}不能为空");
        }
        return $this;
    }

    public function email(string $field, string $label): self
    {
        $val = (string) $this->get($field);
        if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $this->addError($field, "{$label}格式不正确");
        }
        return $this;
    }

    public function min(string $field, int $length, string $label): self
    {
        $val = (string) $this->get($field);
        if ($val !== '' && mb_strlen($val) < $length) {
            $this->addError($field, "{$label}至少需要{$length}个字符");
        }
        return $this;
    }

    public function max(string $field, int $length, string $label): self
    {
        $val = (string) $this->get($field);
        if ($val !== '' && mb_strlen($val) > $length) {
            $this->addError($field, "{$label}不能超过{$length}个字符");
        }
        return $this;
    }

    public function match(string $field, string $other, string $label, string $otherLabel): self
    {
        if ((string) $this->get($field) !== (string) $this->get($other)) {
            $this->addError($field, "{$label}与{$otherLabel}不一致");
        }
        return $this;
    }

    /** 校验某字段在表中唯一，$ignoreId 用于更新时排除自身。 */
    public function unique(string $field, string $table, string $column, string $label, ?int $ignoreId = null): self
    {
        $val = (string) $this->get($field);
        if ($val === '') {
            return $this;
        }
        $pdo = Database::connection();
        $sql = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?";
        $params = [$val];
        if ($ignoreId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $ignoreId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ((int) $stmt->fetchColumn() > 0) {
            $this->addError($field, "该{$label}已被使用");
        }
        return $this;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function first(string $field): string
    {
        return $this->errors[$field][0] ?? '';
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }
}
