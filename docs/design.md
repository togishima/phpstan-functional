# phpstan-functional — Design Doc

- Status: Draft / Proposed
- Date: 2026-12-06
- Scope: PHPStan extension for pragmatic functional programming in PHP
- Package name: `phpstan-functional/rules` (tentative; availability unverified)
- Target: PHP 8.3+ / PHPStan 2.x (initial compatibility matrix to be verified)

## 1. 背景と課題

PHP は値の再代入、参照渡し、オブジェクトの共有可変状態を標準で許容する。readonly や readonly class は有効だが、利用を徹底する仕組みではなく、オブジェクト内部の可変性も保証しない。Setter や意図しない引数の変更が増えると、処理順序への依存、テストの準備コスト、変更影響の把握が難しくなる。

Rust の所有権や借用を PHP 拡張で再現する案も検討したが、今回の目的に対しては過剰である。静的解析と CI を用い、通常の PHP のままで安全な書き方に誘導する。

TypeScript の eslint-plugin-functional に近い位置付けとし、言語機能を増やすのではなく、利用できる言語機能の範囲を制約する。個々のルールの新規性より、一貫したポリシー、段階導入、説明可能な診断を重視する。

## 2. Goals / Non-goals

### Goals

- Immutable by Default: 対象範囲では可変プロパティを明示的な許可制にする。
- Explicit Mutation: 状態変更を実施するメソッドを明示する。
- No Setters: 機械的な状態書き換えを公開 API として提供する設計を抑制する。
- No Hidden Mutation: 検出可能な間接変更を段階的に対象とする。
- Incremental Adoption: 既存の PHPStan の level、baseline、ignore と共存し、狭い範囲から導入する。
- Reuse First: PHPStan 本体と既存ルールの保証を利用し、重複する診断・機能を増やさない。
- CI での機械的な検査により、人間・AI のどちらが書いたコードにも同じ設計制約を適用する。

### Non-goals

- Rust 相当の所有権・ライフタイム、実行時の不変性保証、Zend Engine 改造。
- PHP を純粋関数型言語にすること、すべての I/O を禁止すること。
- Laravel/Eloquent/Collection/Facade、Symfony、特定の DDD レイヤーへの依存禁止。別プロジェクト `phpstan-laravel-architecture`（仮称）で扱う。
- すべてのエイリアス、動的呼び出し、Reflection、ネイティブコードに対する完全な解析。
- 自動リファクタリング（Rector 連携は将来検討）。
- 新しい型システム、専用 CFG エンジンを MVP で開発すること。

## 3. ユーザー体験

以下の API、設定、コマンドは本プロジェクトの提案仕様であり、現時点では未実装。

```bash
composer require --dev phpstan-functional/rules
```

```neon
includes:
    - vendor/phpstan-functional/rules/presets/recommended.neon

parameters:
    level: 8
    paths:
        - src
    functional:
        includeNamespaces:
            - 'App\\Domain\\'
        excludeNamespaces: []
        excludePaths: []
```

実際の配布では NEON の文字列エスケープを実機テストする。名前空間の境界を正規化して比較し、App\\Domain と App\\DomainExtra を混同しない。includeNamespaces が空なら全解析対象、exclude が優先。宣言系ルールと操作系ルールは原則、診断対象コードの字句スコープで判定する。参照先クラスの名前空間とは区別する。

### 許可されるデフォルトのコード

```php
final readonly class Customer
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}

    public function withName(string $name): self
    {
        return new self($name, $this->email);
    }
}
```

### 意図的な可変性

```php
use PhpstanFunctional\Attribute\Mutable;
use PhpstanFunctional\Attribute\Mutates;

final class Counter
{
    #[Mutable(reason: 'Counter is an intentionally stateful accumulator')]
    private int $count = 0;

    #[Mutates(reason: 'Record one event')]
    public function increment(): void
    {
        ++$this->count;
    }

    public function value(): int
    {
        return $this->count;
    }
}
```

許可は二段階。Mutable は書き込み可能な保存先を、Mutates は書き込みを行う操作を宣言する。片方は他方を代替しない。Attribute は静的な契約であり実行時に制御を行わない。理由は空でない文字列リテラルを原則要求する（動的定数等の扱いは実装時に明文化）。クラス単位の広い許可は MVP に入れない。例外には対象範囲の除外または PHPStan の理由付き ignore を使う。

Attribute を本番コードに残すため、`phpstan-functional/attributes` を PHPStan 非依存の小さなランタイムパッケージとして通常の dependencies に入れる。解析器は dev dependency とする。初期開発は単一リポジトリで行い、公開時に分割パッケージの整合性を検証する。Attribute の名前だけ残して本番 autoload が壊れる設計にしない。

## 4. ルールカタログ

| ID | 内容 | Phase | 推奨設定 |
|---|---|---|---|
| functional.requireReadonly | インスタンスプロパティに readonly または Mutable を要求 | MVP | ON |
| functional.invalidMutable | readonly との矛盾、理由なし等を検出 | MVP | ON |
| functional.explicitMutation | 直接的な自身の状態変更に Mutates を要求 | MVP | ON |
| functional.noSetter | public/protected の慣習的な setter を禁止 | MVP | ON |
| functional.noReference | 明示的な参照利用を禁止 | MVP | ON |
| functional.mutableStaticState | 可変 static プロパティの禁止 | MVP | ON |
| functional.noMutablePropertyType | 型から既知の可変オブジェクト保持を検出 | Next | 任意 |
| functional.immutableParameter | 引数オブジェクトへの直接変更、既知の変更操作を禁止 | Next | 任意 |
| functional.noReassignment | ローカル変数の再代入を禁止 | Experimental | OFF |
| functional.hiddenMutation | 間接的な状態変更を検出 | Research | OFF |
| functional.deepImmutability | 再帰的な不変性を検査 | Research | OFF |

名称は暫定だが、公開後は診断 ID を安定した契約として扱う。未実装のルールは設定に含めず、実装済みと誤認させない。

## 5. MVP の詳細仕様

### 5.1 requireReadonly / invalidMutable

- private/protected/public、通常宣言・コンストラクタ昇格を対象とする。
- native readonly class / readonly property は許可。PHPStan の `@readonly` / `@immutable` は既存の保証を再利用する互換モードで許可する（推奨は native）。private mutation を許す PHPDoc は immutable と同一視しない。
- 非 readonly プロパティには Mutable を要求する。Mutable を指定しても native readonly の制約は解除しない。
- Mutable な public/protected プロパティは MVP の推奨設定で禁止し、private に閉じ込める。外部からの書き込み、継承・trait を通じた変更の安全性は別問題。
- プロパティの宣言・初期化・再初期化の合法性は PHP と PHPStan 本体に委ねる。
- PHPStan の ClassPropertyNode 等を利用し、昇格プロパティの二重診断を避ける。PHP 8.4 以降の property hook は spike で確認し、対応できない構文を明示する。

### 5.2 explicitMutation

MVP は直接の `$this` に対する書き込みを扱う。constructor の直接初期化は許す（代入回数や readonly の合法性は core に委譲）。constructor 内の他オブジェクトへの変更、I/O などはこのルールの保証対象外である。`__clone` などの特殊メソッドを一括免除しない。

| 操作例 | MVP |
|---|---|
| `$this->count = 1` | 検出 |
| `$this->count += 1` | 検出 |
| `++$this->count` / `$this->count--` | 検出 |
| `$this->items[] = $item` | 検出 |
| `unset($this->items[0])` | 検出 |
| `[$this->x, $this->y] = $values` | 検出（分割代入のテスト必須） |
| `$this->value ??= 0` | 検出 |
| `$this->child->change()` | 対象外（Next/Research） |
| `$alias = $this; $alias->count++` | 対象外（エイリアス解析） |
| `$this->{$name} = 1` | 動的書き込みとして診断。許可対象が解決できなければ対象不明として扱う |

ネストした配列の根が `$this->property` である場合を直接変更に含める。`$this->child->property` は子オブジェクトへの書き込みであり、根プロパティの Mutable だけで許可してはならない。MVP では別の未解析ケースとしてドキュメント化し、後続で扱う。

実装候補は Assign / AssignOp / PreInc / PostInc / PreDec / PostDec / Unset_ の AST 解析。共通の WriteTargetExtractor で書き込み先を正規化し、対象と許可を照合する。各 PHPStan バージョンで実際に dispatch される Node と Scope をテストする。メソッド内 closure のスコープを安易に親メソッドの許可に継承しない。MVP では closure 内の直接変更を拒否する方針（別の許可モデルは後続）。

### 5.3 noSetter

- public/protected のメソッド名が `set` + 大文字で始まる慣習に一致する場合を禁止する。判定は PHP のメソッド名の大文字小文字非依存性も考慮して、正規化方針をテストする。
- `setup` 等の無関係な名前を誤検出しない。private helper は対象外。`__set` は動的可変性を持つ別ケースとして明示的に禁止する。
- Mutates があっても setter 禁止は解除しない。外部インターフェース実装などは個別の ignore または対象範囲除外で対応する。
- 名前ベースの設計ルールであり、`changeName` が setter と同じ実装でもこのルール単体では検出しない。状態変更検出は explicitMutation の責務。
- 正当な状態遷移（cancel, approve, increment 等）を一律に禁止するものではない。

### 5.4 noReference

- `&` を用いる引数宣言、参照を返す宣言、参照代入、foreach by-reference、closure の by-reference capture を禁止。
- 参照引数を受け取る関数呼び出し（sort 等）は型情報・呼び出し先解決が必要なため Next。単に構文上 `&` がないから安全とは言わない。
- 通常の PHP オブジェクト代入で同一インスタンスを指すことと、PHP の明示的な参照は別である。

### 5.5 mutableStaticState

- 対象クラスの static property 宣言を禁止。定数は許可。
- Mutable による免除は MVP では設けない。必要ならルール単位で無効化または理由付き ignore。
- 関数内 static 変数、global、superglobal の書き込みは Next の副作用ルール候補。MVP で全面的なグローバル状態禁止は保証しない。

## 6. Next / Research の仕様候補

### 6.1 型の不変性

`readonly DateTime` は DateTime 自身の変更を禁止しない。型検査はまず既知の可変型（DateTime, ArrayObject 等）の denylist から始める。完全性を装わない。ユーザーは FQCN ベースの追加設定を行える。

より厳しいモードでは以下を候補とする：scalar/null/enum/DateTimeImmutable、検証済み immutable クラス、許可された要素型の配列。union は全分岐、array shape は全要素を検査する。intersection、generic、再帰型、mixed/object、外部クラスの内部状態には unknown を導入し、fail-open と strict の違いを明記する。PHPStan Type API を利用し、型の文字列比較で実装しない。readonly というクラス修飾子だけで deep immutable と結論づけない。キャッシュと循環検出を必須とする。

### 6.2 引数の read-only by default

```php
function calculate(Order $order): int
{
    $order->cancel(); // 将来: 既知の mutating method の呼び出しを禁止
    return $order->total();
}

function cancel(#[Mutable(reason: 'Command explicitly updates its argument')] Order $order): void
{
    $order->cancel();
}
```

上記の parameter 向け Mutable は Next の候補（MVP の Attribute target は property のみ）。引数の配列へのローカルな再代入と、共有オブジェクトの変更を区別する。インターフェース・継承・union の呼び出し先解決、別名、参照渡しを段階的に扱う。読み取り専用の引数を Mutable な引数へ渡す契約違反も将来検査する。

### 6.3 ローカル変数の再代入

単なる Assign の出現回数では、if/else の排他的な初期化、ループ、catch、foreach、分割代入を正しく扱えない。既存の PHPStan のフロー情報を調査し、必要な解析が安定 API でできるか判断する。ローカル変数への Attribute は PHP の通常構文で付与できないため、許可構文は PHPDoc などを検討する。MVP に入れない。

### 6.4 間接的変更・副作用

`Mutates` の宣言を呼び出し先から伝播させる解析を検討する。PHPStan の Collector、PHPStan 既存 purity 機能、既存 effect-system を候補とし、重複実装を避ける。動的ディスパッチ、再帰、未知の依存関数、callback の扱いが課題。pure（I/O や時刻も対象）と mutation-free（状態変更が対象）は別契約とする。

## 7. アーキテクチャ

```text
PHP source + PHPStan config
  -> PHPStan parser / Scope / reflection
  -> ScopeFilter
  -> Rule adapters
       -> MutationTargetExtractor
       -> AttributePolicy
       -> TypeMutabilityClassifier (Next)
  -> RuleErrorBuilder (stable identifiers)
  -> PHPStan output / baseline / CI
```

最初は以下の構成とする。機能が増えるまで独立した解析フレームワークは作らない。

```text
packages/
  attributes/src/{Mutable,Mutates}.php
  rules/
    src/Rule/
    src/Support/
    config/services.neon
    presets/recommended.neon
    presets/strict.neon     # Next 以降、実装済みのみ
    tests/Rule/
    tests/Fixtures/
    tests/Integration/
    composer.json
README.md
CHANGELOG.md
docs/rules/
```

- Rule は PHPStan の `Rule<TNode>` インターフェースを実装し、processNode で検査する。
- Scope・Reflection を使用してクラス名、宣言、Attribute、型を解決する。ソーステキストの regex 解析は行わない（setter の命名判定等は例外）。
- Rule サービスを `phpstan.rules.rule` に登録。NEON の parametersSchema で設定値を検証する。具体的な API と設定形式は P0 で固定する。
- グローバルな可変状態、解析順序への依存、PHPStan 内部 API の直接利用を避ける。
- PHPStan の通常の解析レベルを置換しない。明示的な includes で有効化し、extension-installer により意図せず全プロジェクトを厳格化しない。

## 8. 既存 OSS の再利用方針

| 候補 | 利用方針 |
|---|---|
| PHP / PHPStan 本体 | native readonly・PHPDoc readonly の合法性検査を委譲 |
| phpstan/phpstan-strict-rules | 利用者が併用可能。全ルールを強制依存にしない |
| Phauthentic/phpstan-rules | Forbidden Accessors、readonly 関連ルールを評価。Mutable との組み合わせが不可能なら小さな専用ルールを作る |
| shipmonk/phpstan-rules | readonly 関連の適用範囲・除外を評価。既存ルールと重複診断しない |
| DaveLiddament/phpstan-architecture-rules | Value Object 等の型制約を Next の候補として評価 |
| DaveLiddament/phpstan-effect-system | 間接的な副作用の候補。実際の検出能力・依存関係を後続で検証 |
| eslint-plugin-functional | UX、preset、ルール粒度の参考。直接依存はしない |

再利用は「依存を増やす」ことと同義ではない。既存の公開契約を利用できる場合に優先し、他パッケージの内部クラスや不安定な API に依存しない。P0 で既存実装のライセンス、バージョン、ルール設定、例外可否、診断 ID、依存制約を比較し、採用・併用・独自実装を ADR に残す。ソースのコピーを前提にしない。現時点ではどの OSS も動作検証していない。

## 9. 導入と運用

1. 特定の名前空間またはディレクトリだけに recommended を有効化。
2. 現存の違反は必要に応じて PHPStan baseline に退避（新規違反は許さない）。既存 baseline を上書きしない。
3. 修正できる違反を順次削除。正当な状態変更は Mutable / Mutates で理由を残す。
4. 適用範囲を広げる。strict/experimental は別途評価後に有効化する。

ルールごとの ON/OFF と対象範囲を提供する。未解析ケースは docs に明示し、解析成功を「不変性の証明」と宣伝しない。診断は違反箇所、理由、推奨修正を含む。例: `Property Counter::$count must be readonly or explicitly marked #[Mutable].` / `Mutation of $this->count requires #[Mutates] on increment().`

## 10. テストと品質ゲート

PHPStan の RuleTestCase で実ファイルを解析し、行番号・メッセージ・識別子を検証できる方法を P0 で確定する（必要なら integration test で JSON 出力を検査）。

- 正常・異常を各ルールに用意。許可属性と非許可属性、理由なし、名前衝突、import/alias/FQCN を含める。
- promoted properties、trait、継承、anonymous class、readonly class、clone、property hook、配列の多段書き込み、複合代入、分割代入、closure を検証する。
- ScopeFilter: namespace 境界、除外優先、空設定、名前空間なし、解析対象ファイルのパスを検証する。
- 各 rule の ON/OFF、preset 読み込み、既存 PHPStan baseline/ignore、他の拡張との併用を統合テストする。
- PHP 8.3/8.4/8.5 とサポート対象 PHPStan 2.x の下限・上限を CI matrix で検証（実際の互換バージョンで調整）。
- `composer install --no-dev` 後に Attribute が autoload / Reflection で利用可能なことを確認する。
- 同一設定の PHPStan 自体の解析結果に加え、既知の違反 fixture が新規の識別子を出すことを検査する。
- 非公開の実プロジェクトに依存せず、小規模な独立 PHP fixture project を作り、クリーンコード・レガシーコードの両方に適用する。

性能の初期目標: 約1万行の固定 fixture を使い、同じ PHPStan 設定・cache 条件・プロセス数で拡張あり/なしを各5回以上測定。median の時間増加 15% 以内を目安とする。未達なら profile と原因を記録してリリース判断する。数値は未計測の暫定目標である。

## 11. リリース計画

### P0: Feasibility Spike

- 既存 OSS の比較表と ADR。
- 最小 Rule と NEON の登録、RuleTestCase、stable error identifier の実動確認。
- ClassPropertyNode による通常/昇格宣言、Attribute の FQCN 解決、書き込み Node と Scope の検証。
- PHP 8.4 hook / trait / closure の挙動と未対応範囲を文書化。
- 互換性・パッケージ配布方式を固定する。

### P1: MVP / v0.1

- 5系統のルール（readonly/属性検査、直接 mutation、setter、参照、static property）と recommended preset。
- 適用範囲設定、診断、テスト、README、各ルールの説明、既存プロジェクト導入例。
- Composer でクリーンインストール可能であることを統合テスト。
- すべての MVP の検出対象例がテストに通り、未解析ケースが明記されていることをリリース条件とする。

### P2: 型と引数の検査 / v0.2 以降

既知 mutable 型、参照引数を取る関数、引数への直接書き込みと既知 Mutates 呼び出し。採用実績や誤検出のフィードバックから優先順位を決める。

### P3: Experimental

CFG を要する再代入、再帰的不変性、呼び出しグラフの mutation 伝播。技術検証後に個別に判断。MVP の成功条件ではない。

## 12. リスク / 決定事項

- PHP のオブジェクト同一性と参照共有: 静的な近似しか行わない。保証範囲を各ルールの docs で明示する。
- 過剰な false positive: 推奨 preset は確実な構文パターン中心。setter の命名は意図的に heuristic とする。
- 既存 OSS との重複: P0 で確認し、同一違反の二重診断を避ける。新規性はルールの集合と一貫した opt-in mutation の契約に置く。
- PHPStan API 変更: 公開 API を優先、CI matrix を実施。サポート範囲を Composer に反映する。
- 許可属性の乱用: 理由を必須とし、狭いスコープを基本にする。理由が適切かは人間のレビューで確認する。
- Laravel 固有の制約を混ぜない: `phpstan-laravel-architecture` とは独立。相互依存なし。両方を導入する利用者はそれぞれ設定する。
- 仮決定: PHP 8.3+、PHPStan 2.x、パッケージ名、Attribute 名、性能目標、MVP ルール構成。実動検証を経て ADR で変更可能。

## 13. 参考資料

- PHPStan Custom Rules: https://phpstan.org/developing-extensions/rules
- PHPStan Scope: https://phpstan.org/developing-extensions/scope
- PHPStan PHPDocs: https://phpstan.org/writing-php-code/phpdocs-basics
- PHPStan Configuration: https://phpstan.org/config-reference
- PHPStan Extension Library: https://phpstan.org/user-guide/extension-library
- PHP readonly properties: https://www.php.net/manual/en/language.oop5.properties.php
- Phauthentic: https://github.com/Phauthentic/phpstan-rules
- ShipMonk: https://github.com/shipmonk-rnd/phpstan-rules
- PHPStan Strict Rules: https://github.com/phpstan/phpstan-strict-rules
- Architecture Rules: https://github.com/DaveLiddament/phpstan-architecture-rules
- Effect System: https://packagist.org/packages/dave-liddament/phpstan-effect-system
- ESLint Functional: https://github.com/eslint-functional/eslint-plugin-functional

## 14. 実装エージェントへの指示

この Design Doc に従い、まず P0 を実装・検証する。既存 OSS を実際に調査し、採用可否と判断理由を ADR に記録する。README の記述をそのまま信用せず、Composer でインストールして最小 fixture に対して実行する。PHPStan の public API のみで目的を満たせるか確認する。

P0 の成果を踏まえ、P1 を小さな PR に分割して実装する。すべてのルールに正常系・異常系の fixture、診断 ID、設定例、検出限界を用意する。Laravel 固有のルール、Rust 拡張、全プログラムの alias/CFG 解析は作らない。検証できない仕様は実装済みと報告せず、未対応の理由と代替案を記録する。
