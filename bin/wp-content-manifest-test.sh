#!/bin/sh
#
# bin/wp-content-manifest.sh のテスト。誤ったマニフェストを確実に弾くかを確かめる。
# awk の実装（mawk・gawk・BSD awk）で挙動が違わないかを見るため、CI（.github/workflows/wordpress.yml）でも実行する。
#
# 使い方: bin/wp-content-manifest-test.sh

S="$(cd "$(dirname "$0")" && pwd)/wp-content-manifest.sh"
pass=0; fail=0
T="$(mktemp -d)"
mkdir -p "$T/mu-plugins" && touch "$T/mu-plugins/a.php" "$T/db.php"
check() { # 名前 期待(ok|ng) マニフェスト本文
	printf '%s\n' "$3" > "$T/.wp-content-manifest"
	out="$(sh "$S" "$T/.wp-content-manifest" 2>&1)"; code=$?
	if { [ "$2" = ok ] && [ $code -eq 0 ]; } || { [ "$2" = ng ] && [ $code -ne 0 ]; }; then pass=$((pass+1)); r=PASS; else fail=$((fail+1)); r=FAIL; fi
	echo "$r [$1] exit=$code: $(echo "$out" | tr '\n' '|')"
}
check '正しい形式' ok "# c
deploy    mu-plugins/a.php   # x
deploy db.php
unmanaged hamepub/
unmanaged cache/"
expected="$(printf 'mu-plugins/a.php\ndb.php')"
if [ "$out" = "$expected" ]; then pass=$((pass+1)); echo "PASS [deploy の行だけを出す]"; else fail=$((fail+1)); echo "FAIL [deploy の行だけを出す]: $out"; fi
check '種類の打ち間違い' ng "deploi db.php"
check '..を含む' ng "deploy mu-plugins/../db.php"
check '先頭の..' ng "deploy ../wp-config.php"
check '絶対パス' ng "deploy /etc/passwd"
check 'ドットファイル' ng "deploy .htaccess"
check 'deployにディレクトリ' ng "deploy mu-plugins/"
mkdir -p "$T/themes/hametuha" "$T/mu-plugins/sub" && touch "$T/themes/hametuha/style.css" "$T/mu-plugins/sub/b.php"
check 'テーマ配下' ng "deploy themes/hametuha/style.css"
check 'mu-plugins の下の階層' ng "deploy mu-plugins/sub/b.php"
check 'ファイルが無い' ng "deploy mu-plugins/nothing.php"
check 'deployが0行' ng "unmanaged cache/"
check '空ファイル' ng ""
check '列が多い' ng "deploy db.php extra"
check '列が少ない' ng "deploy"
check 'タブ区切り' ok "$(printf 'deploy\tdb.php')"
check 'CRLF' ng "$(printf 'deploy db.php\r')"
check 'スペースを含むパス' ng "deploy my file.php"
rm -f "$T/.wp-content-manifest"; out="$(sh "$S" "$T/.wp-content-manifest" 2>&1)" && { echo "FAIL [マニフェスト無し]"; fail=$((fail+1)); } || { echo "PASS [マニフェスト無し]: $out"; pass=$((pass+1)); }
rm -rf "$T"
echo "awk: $(awk --version 2>/dev/null | head -1 || awk -W version 2>&1 | head -1)"
echo "pass=$pass fail=$fail"
[ "$fail" -eq 0 ]
