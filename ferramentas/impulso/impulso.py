"""Impulso - leitura e diagnostico da divulgacao da Red Fox e do Rigo Nandes. Python puro, sem instalar nada.

  python impulso.py ler medicoes/AAAA-MM-DD-<playlist>.json    diagnostico na tela e em relatorios/
  python impulso.py pagina <config.json> <modelo.html> <saida.html>   monta a pagina de download gate ou aviso

Este programa so le numeros e escreve relatorio. Nao publica, nao gasta e nao fala com a Meta.
"""
import html, json, math, re, sys
from pathlib import Path

AQUI = Path(__file__).resolve().parent
ETAPAS = [  # chave da meta, de, para, nome da barreira, o que fazer
    ("clique_por_impressao", "impressoes", "cliques", "o anuncio nao gera clique (gancho ou publico)",
     "Trocar a 1a frase e a 1a cena, mantendo publico e verba iguais."),
    ("visita_por_clique", "cliques", "visitas", "clicam, mas a pagina nao carrega ou o clique foi sem querer",
     "Ver o posicionamento dos cliques e o peso da pagina."),
    ("toque_por_visita", "visitas", "toques", "chegam na pagina e nao tocam no botao",
     "Primeiro conferir a qualidade do trafego (posicionamento); depois testar UMA mudanca na pagina."),
    ("app_por_toque", "toques", "app_ok", "tocam, mas o Spotify nao abre",
     "Separar por aparelho no GoatCounter (app-preso) e testar no celular."),
    ("salvamento_por_app", "app_ok", "salvamentos_novos", "abrem a playlist e nao salvam",
     "O problema e a playlist: primeiras 5 faixas, capa, descricao e se cumpre o que o anuncio promete."),
]


def taxa(parte, todo):
    return None if parte is None or not todo else parte / todo


def faixa(parte, todo, z=1.96):
    """Intervalo de Wilson de 95%: onde a taxa real pode estar com esta amostra."""
    p = min(parte / todo, 1)
    d = 1 + z * z / todo
    c = (p + z * z / (2 * todo)) / d
    m = z * math.sqrt(p * (1 - p) / todo + z * z / (4 * todo * todo)) / d
    return max(0, c - m), min(1, c + m)


def pct(x):
    return "sem dado" if x is None else f"{x * 100:.1f}%".replace(".", ",")


def eur(x):
    return "sem dado" if x is None else f"€{x:.2f}".replace(".", ",")


def validar(m):
    for k in ("playlist", "data", "dias", "gasto", "impressoes", "cliques", "visitas", "toques", "app_ok"):
        if k not in m:
            raise SystemExit(f"Falta '{k}' na medicao. Use null se nao deu para medir; nunca invente.")
    for k, v in m.items():
        if k in ("dias", "gasto", "impressoes", "cliques", "visitas", "toques", "app_ok", "salvamentos_novos") and v is not None and v < 0:
            raise SystemExit(f"'{k}' negativo: confira a leitura.")


def barreira(m, cfg):
    """Primeira etapa cuja faixa inteira fica abaixo da meta. Retorna (etapa, situacao)."""
    suspeita = None
    for et in ETAPAS:
        chave, a, b = et[:3]
        de, para = m.get(a), m.get(b)
        if de is None or para is None or de == 0:
            continue
        baixo, alto = faixa(min(para, de), de)
        if alto < cfg["metas"][chave]:
            return et, "clara"
        if suspeita is None and para / de < cfg["metas"][chave]:
            suspeita = et
    return suspeita, "suspeita" if suspeita else "nenhuma"


def completa(m, cfg):
    mi = cfg["minimos"]
    return (m["dias"] or 0) >= mi["dias"] and (m["visitas"] or 0) >= mi["visitas"] and m.get("salvamentos_novos") is not None


def veredito(m, cfg):
    if not completa(m, cfg):
        return "CEDO DEMAIS", "Falta tempo, visita ou o numero de salvamentos. Nao mudar verba nem abandonar com base nisto."
    novos, alvo = m["salvamentos_novos"], cfg["metas"]["euros_por_salvamento"]
    custo = m["gasto"] / novos if novos else None
    if custo is not None and custo <= alvo:
        return "CONTINUAR", f"{novos} salvamentos a {eur(custo)}, dentro do alvo de {eur(alvo)}."
    ruins = m.get("leituras_ruins_seguidas", 0) + 1
    if ruins >= 3:
        return "PARAR O ANUNCIO DESTA PLAYLIST", f"{ruins} leituras completas seguidas fora do alvo, com uma mudanca testada em cada. A playlist fica no ar; a verba vai para outra."
    return "CORRIGIR A BARREIRA", f"Fora do alvo ({eur(custo) if custo else 'nenhum salvamento'}). Leitura ruim {ruins} de 3: mudar uma coisa e medir de novo."


def criativos(m, cfg):
    total = {}
    for c in m.get("criativos", []):
        t = total.setdefault(c["nome"], {"impressoes": 0, "cliques": 0, "gancho": c.get("gancho", "")})
        t["impressoes"] += c["impressoes"]
        t["cliques"] += c["cliques"]
    lista = sorted(total.items(), key=lambda x: -(taxa(x[1]["cliques"], x[1]["impressoes"]) or 0))
    minimo = cfg["minimos"]["cliques_por_criativo"]
    aptos = [(n, t) for n, t in lista if t["cliques"] >= minimo]
    vence = None
    if len(aptos) >= 2:
        (n1, a), (_, b) = aptos[0], aptos[1]
        if faixa(a["cliques"], a["impressoes"])[0] > faixa(b["cliques"], b["impressoes"])[1]:
            vence = n1
    return lista, vence


def relatorio(m, cfg):
    validar(m)
    r = [f"# Impulso - {m['playlist']} - {m['data']}", ""]
    v, porque = veredito(m, cfg)
    et, sit = barreira(m, cfg)
    r += [f"**Veredito:** {v}. {porque}", ""]
    if et:
        r += [f"**Barreira ({sit}):** {et[3]}.", f"**Proximo passo:** {et[4]}", ""]
    else:
        r += ["**Barreira:** nenhuma etapa abaixo da meta com estes numeros.", ""]
    r += ["| Etapa | Numero | Taxa | Pode estar entre | Meta |", "|---|---|---|---|---|"]
    for chave, a, b, *_ in ETAPAS:
        de, para = m.get(a), m.get(b)
        t = taxa(para, de)
        f = "sem dado"
        if t is not None:
            lo, hi = faixa(min(para, de), de)
            f = f"{pct(lo)} a {pct(hi)}"
        r.append(f"| {a} -> {b} | {de if de is not None else '?'} -> {para if para is not None else '?'} | {pct(t)} | {f} | {pct(cfg['metas'][chave])} |")
    r += ["", f"Gasto {eur(m['gasto'])} em {m['dias']} dia(s) · {eur(taxa(m['gasto'], m['cliques']))} por clique · "
              f"{eur(taxa(m['gasto'], m['toques']))} por toque · {eur(taxa(m['gasto'], m.get('salvamentos_novos')))} por salvamento", ""]
    pos = m.get("posicionamentos", [])
    if pos:
        soma = sum(p["impressoes"] for p in pos)
        fracos = [p for p in pos if p["nome"] in cfg["posicionamentos_fracos"]]
        parte = taxa(sum(p["impressoes"] for p in fracos), soma)
        if parte and parte > 0.2:
            r += [f"**Alerta de posicionamento:** {pct(parte)} das exibicoes sairam em {', '.join(sorted({p['nome'] for p in fracos}))}, "
                  "onde o video quase nao e visto. Isso distorce a comparacao dos criativos.", ""]
    lista, vence = criativos(m, cfg)
    if lista:
        r += ["| Criativo | Gancho | Exibicoes | Cliques | Taxa |", "|---|---|---|---|---|"]
        r += [f"| {n} | {t['gancho']} | {t['impressoes']} | {t['cliques']} | {pct(taxa(t['cliques'], t['impressoes']))} |" for n, t in lista]
        r += ["", f"**Criativo vencedor:** {vence}." if vence else
              f"**Criativo vencedor:** ainda nenhum. Precisa de {cfg['minimos']['cliques_por_criativo']} cliques em cada um dos dois primeiros e diferenca maior que o acaso.", ""]
    if m.get("observacoes"):
        r += ["**Observacoes da leitura**"] + [f"- {o}" for o in m["observacoes"]] + [""]
    return "\n".join(r)


MARCAS = {
    "redfox": {
        "LANG": "en", "NOME": "Red Fox Records", "SITE": "https://redfoxberlin.rigoland.nl", "CONTADOR": "/redfox",
        "ICONE": "../../logo.png", "PRIVACIDADE": "../../privacy/",
        "CORES": "--bg:#0E0E0E;--fox:#FF5A1F;--no-botao:#0E0E0E;--cream:#F3EBDD;--mute:#A39B8E;--line:rgba(243,235,221,.16);",
        "LETRA": "font-family:Anton,Impact,sans-serif;font-weight:400;font-size:2rem;line-height:1.15;text-transform:uppercase;",
        "FONTES": '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&display=swap">',
        "T_EMAIL": "Your email", "T_EXEMPLO": "name@example.com", "T_PRIVACIDADE": "Privacy",
        "T_NOVIDADES": "Also tell me about new Red Fox playlists and releases (optional).",
        "T_APAGAR": "Delete your address any time with one tap.",
        "download": ("Send me the download", "We email you a link to confirm, and the download starts there."),
        "release": ("Tell me when it's out", "We email you once to confirm and once on release day."),
    },
    "rigo": {
        "LANG": "pt-BR", "NOME": "Rigo Nandes", "SITE": "https://rigonandes.rigoland.nl", "CONTADOR": "/l",
        "ICONE": "../../favicon-32.png", "PRIVACIDADE": "../../privacidade/",
        "CORES": "--bg:#0F0E0C;--fox:#E63B2E;--no-botao:#fff;--cream:#F1EDE4;--mute:#A8A297;--line:rgba(241,237,228,.14);",
        "LETRA": "font-family:Georgia,'Times New Roman',serif;font-size:1.7rem;line-height:1.2;",
        "FONTES": "",
        "T_EMAIL": "Seu e-mail", "T_EXEMPLO": "nome@exemplo.com", "T_PRIVACIDADE": "Privacidade",
        "T_NOVIDADES": "Quero saber também das próximas músicas do Rigo Nandes (opcional).",
        "T_APAGAR": "Dá para apagar seu e-mail com um toque quando quiser.",
        "download": ("Quero baixar", "Você recebe um e-mail para confirmar, e o download começa ali."),
        "release": ("Me avisa quando sair", "Você recebe um e-mail para confirmar e outro no dia do lançamento."),
    },
}


def pagina(item, modelo):
    marca = MARCAS.get(item.get("marca", "redfox"))
    if not marca:
        raise SystemExit("marca deve ser 'redfox' ou 'rigo'.")
    if item["tipo"] not in ("release", "download"):
        raise SystemExit("tipo deve ser 'download' ou 'release'.")
    if not re.fullmatch(r"[a-z0-9-]+", item["slug"]):
        raise SystemExit("slug: so letras minusculas, numeros e hifen.")
    botao, explica = marca[item["tipo"]]
    crus = {k: v for k, v in marca.items() if isinstance(v, str)}  # textos nossos, sem escapar
    textos = {"TITULO": item["titulo"], "FRASE": item["frase"], "CAPA": item["capa"], "SLUG": item["slug"], "BOTAO": botao, "EXPLICA": explica}
    campos = {**crus, **{k: html.escape(v, quote=True) for k, v in textos.items()}}
    faltam = set(re.findall(r"{{(\w+)}}", modelo)) - set(campos)
    if faltam:
        raise SystemExit(f"Campo sem preencher no modelo: {', '.join(sorted(faltam))}")
    return re.sub(r"{{(\w+)}}", lambda m: campos[m[1]], modelo)


def main(a):
    if len(a) == 2 and a[0] == "ler":
        cfg = json.loads((AQUI / "config.json").read_text(encoding="utf-8"))
        m = json.loads(Path(a[1]).read_text(encoding="utf-8"))
        texto = relatorio(m, cfg)
        saida = AQUI / "relatorios" / (Path(a[1]).stem + ".md")
        saida.parent.mkdir(exist_ok=True)
        saida.write_text(texto, encoding="utf-8")
        sys.stdout.reconfigure(encoding="utf-8")
        print(texto)
        print("Salvo em", saida)
    elif len(a) == 4 and a[0] == "pagina":
        item = json.loads(Path(a[1]).read_text(encoding="utf-8"))
        Path(a[3]).write_text(pagina(item, Path(a[2]).read_text(encoding="utf-8")), encoding="utf-8")
        print("Pagina montada em", a[3])
    else:
        raise SystemExit(__doc__)


if __name__ == "__main__":
    main(sys.argv[1:])
