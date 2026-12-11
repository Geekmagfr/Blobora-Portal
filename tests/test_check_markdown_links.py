"""Non-régression des liens locaux et de la convention d'images Aide (ADR 0035)."""
import os
import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools"))
from check_markdown_links import check, changed_markdown


class MarkdownLinksTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        old_cwd = Path.cwd()
        os.chdir(self.temp.name)
        self.addCleanup(os.chdir, old_cwd)

    def write(self, name, content=""):
        path = Path(name)
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")
        return path

    def test_catalogue_flux(self):
        article = self.write("src/Core/Aide/fr/administration/catalogue-versions.md",
                             "![Schéma](images/catalogue-flux.webp)")
        self.write("src/Core/Aide/fr/images/catalogue-flux.webp")
        self.assertEqual([], check(article))

    def test_module_extension_and_languages(self):
        for root in ("src/Modules/Stock/Aide/fr", "src/Modules/Aide/Aide/en",
                     "extensions/parrainage/Aide/de"):
            for name in ("presentation.md", "rubrique/article.md"):
                with self.subTest(root=root, name=name):
                    article = self.write(f"{root}/{name}", "![Image](images/pret-1.jpg)")
                    self.write(f"{root}/images/pret-1.jpg")
                    self.assertEqual([], check(article))
                    self.assertEqual([], check(article.resolve()))

    def test_no_fallback_to_rubrique_or_other_language_or_component(self):
        article = self.write("src/Core/Aide/fr/administration/article.md",
                             "![Image](images/absente.png)")
        for root in ("src/Core/Aide/fr/administration", "src/Core/Aide/en",
                     "src/Modules/Stock/Aide/fr"):
            self.write(f"{root}/images/absente.png")
        self.assertEqual(1, len(check(article)))
        self.assertIn("images/absente.png", check(article)[0])

    def test_directory_is_not_an_image(self):
        article = self.write("src/Core/Aide/fr/administration/article.md",
                             "![Image](images/dossier.webp)")
        Path("src/Core/Aide/fr/images/dossier.webp").mkdir(parents=True)
        self.assertEqual(1, len(check(article)))

    def test_ordinary_link_in_help_stays_relative_to_document(self):
        article = self.write("src/Core/Aide/fr/administration/article.md",
                             "[Lien](images/local.png)")
        self.write("src/Core/Aide/fr/images/local.png")
        self.assertEqual(1, len(check(article)))
        self.write("src/Core/Aide/fr/administration/images/local.png")
        self.assertEqual([], check(article))

    def test_markdown_outside_help_stays_relative(self):
        article = self.write("docs/Aide/fr/rubrique/article.md",
                             "![Image](images/exemple.png)")
        self.write("docs/Aide/fr/images/exemple.png")
        self.assertEqual(1, len(check(article)))
        self.write("docs/Aide/fr/rubrique/images/exemple.png")
        self.assertEqual([], check(article))

    def test_generic_links_and_code_fences(self):
        article = self.write("docs/article.md", """[Local](<avec espace.md>)
[Encodé](avec%20espace.md#titre)
[Externe](https://example.org/a)
[Ancre](#titre)
[Aide](aide:core.bienvenue)
```md
![Exemple](images/absente.png)
```
""")
        self.write("docs/avec espace.md")
        self.assertEqual([], check(article))
        article.write_text("```md\n", encoding="utf-8")
        self.assertIn("bloc de code", check(article)[0])

    def test_missing_generic_link(self):
        article = self.write("docs/article.md", "[Absent](absent.md)")
        self.assertEqual(1, len(check(article)))

    def test_changed_markdown_zero_base(self):
        doc = self.write("docs/article.md")
        with patch("check_markdown_links.subprocess.check_output", return_value=str(doc) + "\n") as git:
            self.assertEqual([doc], changed_markdown("0" * 40, "head"))
            git.assert_called_once_with(["git", "ls-files"], text=True)

    def test_changed_markdown_checker_or_test_change_scans_all(self):
        doc = self.write("docs/article.md")
        for changed in ("tools/check_markdown_links.py", "tests/test_check_markdown_links.py"):
            with self.subTest(changed=changed), patch(
                "check_markdown_links.subprocess.check_output",
                side_effect=[changed + "\n", f"{doc}\n{changed}\n"],
            ) as git:
                self.assertEqual([doc], changed_markdown("base", "head"))
                self.assertEqual(2, git.call_count)

    def test_changed_markdown_normal_diff(self):
        doc = self.write("docs/article.md")
        self.write("docs/unchanged.md")
        with patch("check_markdown_links.subprocess.check_output", return_value=str(doc) + "\n") as git:
            self.assertEqual([doc], changed_markdown("base", "head"))
            git.assert_called_once_with(["git", "diff", "--name-only", "base", "head"], text=True)


if __name__ == "__main__":
    unittest.main()
