#!/bin/sh
#
# .wp-content-manifest の deploy の行（本番の wp-content に置くファイル）を1行ずつ出す。
#
# 形式の誤り、deploy に書いたディレクトリ、リポジトリに無いファイル、deploy が0行のときは
# GitHub Actions の注釈（::error）を標準エラーに出して失敗する。
# 形式は .wp-content-manifest の冒頭を参照。awk は POSIX の範囲だけを使う（mawk・gawk・BSD awk で動く）。
#
# 使い方: bin/wp-content-manifest.sh [マニフェストのパス]
#   マニフェストのあるディレクトリをリポジトリのルートとして、ファイルの有無を確かめる

set -eu

manifest="${1:-.wp-content-manifest}"
if [ ! -f "$manifest" ]; then
	echo "::error::$manifest not found" >&2
	exit 1
fi
root="$(dirname "$manifest")"

files="$(awk -v name="$manifest" '
	{ sub(/#.*/, "") }
	NF == 0 { next }
	NF != 2 || ($1 != "deploy" && $1 != "unmanaged") || $2 !~ /^[A-Za-z0-9][A-Za-z0-9._-]*(\/[A-Za-z0-9][A-Za-z0-9._-]*)*\/?$/ {
		printf "::error file=%s,line=%d::invalid line\n", name, NR > "/dev/stderr"; bad = 1; next
	}
	$1 == "deploy" && $2 ~ /\/$/ {
		printf "::error file=%s,line=%d::deploy must be a file\n", name, NR > "/dev/stderr"; bad = 1; next
	}
	# 置けるのは wp-content 直下（drop-in）と mu-plugins 直下だけ。テーマ・プラグイン・uploads を上書きさせない
	$1 == "deploy" && $2 !~ /^[^\/]+$/ && $2 !~ /^mu-plugins\/[^\/]+$/ {
		printf "::error file=%s,line=%d::deploy must be directly under wp-content or mu-plugins\n", name, NR > "/dev/stderr"; bad = 1; next
	}
	$1 == "deploy" { print NR, $2; n++ }
	END {
		if (!n) printf "::error file=%s::no deploy entries\n", name > "/dev/stderr"
		exit (bad || !n)
	}
' "$manifest")"

missing=0
echo "$files" | while read -r line path; do
	if [ ! -f "$root/$path" ]; then
		echo "::error file=$manifest,line=$line::$path does not exist" >&2
		exit 1
	fi
done || missing=1
[ "$missing" -eq 0 ] || exit 1

echo "$files" | cut -d ' ' -f 2-
