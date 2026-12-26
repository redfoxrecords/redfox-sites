import json, sys, unittest
from pathlib import Path
R = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(R))
import impulso as i
CFG = json.loads((R / "config.json").read_text(encoding="utf-8"))
def med(**k):
    return {**dict(playlist="T", data="2027-01-02", dias=7, gasto=21, impressoes=20000, cliques=600, visitas=500, toques=300, app_ok=270, salvamentos_novos=100), **k}
class T(unittest.TestCase):
    def test_saudavel_continua(self):
        self.assertEqual(i.veredito(med(), CFG)[0], "CONTINUAR"); self.assertEqual(i.barreira(med(), CFG)[1], "nenhuma")
    def test_um_dia_nao_condena(self):
        self.assertEqual(i.veredito(med(dias=1), CFG)[0], "CEDO DEMAIS")
        self.assertEqual(i.veredito(med(salvamentos_novos=None), CFG)[0], "CEDO DEMAIS")
    def test_barreira_em_cada_etapa(self):
        for k, v, et in (("cliques", 60, "clique_por_impressao"), ("visitas", 200, "visita_por_clique"), ("toques", 50, "toque_por_visita"), ("app_ok", 100, "app_por_toque"), ("salvamentos_novos", 10, "salvamento_por_app")):
            e, s = i.barreira(med(**{k: v}), CFG); self.assertEqual((e[0], s), (et, "clara"))
    def test_parar_so_na_terceira(self):
        self.assertEqual(i.veredito(med(salvamentos_novos=3), CFG)[0], "CORRIGIR A BARREIRA")
        self.assertTrue(i.veredito(med(salvamentos_novos=0, leituras_ruins_seguidas=2), CFG)[0].startswith("PARAR"))
    def test_criativo_precisa_de_amostra(self):
        c = lambda n, im, cl: dict(nome=n, impressoes=im, cliques=cl)
        self.assertIsNone(i.criativos(med(criativos=[c("a", 20, 4), c("b", 900, 9)]), CFG)[1])
        self.assertEqual(i.criativos(med(criativos=[c("a", 1000, 80), c("b", 1000, 30)]), CFG)[1], "a")
    def test_dado_faltando_para(self):
        m = med(); del m["toques"]
        with self.assertRaises(SystemExit): i.relatorio(m, CFG)
    def test_zero_nao_quebra(self):
        i.relatorio(med(gasto=0, impressoes=0, cliques=0, visitas=0, toques=0, app_ok=0, salvamentos_novos=0), CFG)
    def test_pagina_escapa(self):
        p = i.pagina(dict(tipo="download", slug="x", titulo='<b>"', frase="f", capa="c"), "{{TITULO}}{{SLUG}}")
        self.assertEqual(p, "&lt;b&gt;&quot;x")
    def test_cada_marca_com_a_sua_cara(self):
        mod = "{{LANG}}|{{SITE}}|{{BOTAO}}|{{CONTADOR}}|{{T_NOVIDADES}}"
        it = dict(tipo="release", slug="x", titulo="t", frase="f", capa="c")
        rf, rn = i.pagina(it, mod), i.pagina({**it, "marca": "rigo"}, mod)
        self.assertIn("redfoxberlin", rf); self.assertNotIn("Rigo", rf)
        self.assertIn("rigonandes", rn); self.assertIn("Me avisa", rn); self.assertNotIn("Red Fox", rn)
        with self.assertRaises(SystemExit): i.pagina({**it, "marca": "outra"}, mod)
    def test_campo_desconhecido_para(self):
        with self.assertRaises(SystemExit): i.pagina(dict(tipo="download", slug="x", titulo="t", frase="f", capa="c"), "{{NADA}}")
unittest.main()
