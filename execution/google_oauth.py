"""Credenciais OAuth2 do Google usadas pelos relatórios (ga_report.py e gsc_report.py)."""
import os
import sys

from google.auth.transport.requests import Request
from google.oauth2.credentials import Credentials


def _salvar_token(creds: Credentials, arquivo: str) -> None:
    with open(arquivo, "w") as f:
        f.write(creds.to_json())


def obter_credenciais(escopos: list[str], arquivo_token: str, servico: str, escopo_curto: str) -> Credentials:
    """Token salvo → renovação → GOOGLE_REFRESH_TOKEN do .env. Sai com 1 se não der."""
    creds = None

    if os.path.exists(arquivo_token):
        creds = Credentials.from_authorized_user_file(arquivo_token)

    if creds and creds.valid:
        return creds

    if creds and creds.expired and creds.refresh_token:
        creds.refresh(Request())
        _salvar_token(creds, arquivo_token)
        return creds

    client_id = os.getenv("GOOGLE_CLIENT_ID")
    client_secret = os.getenv("GOOGLE_CLIENT_SECRET")
    refresh_token = os.getenv("GOOGLE_REFRESH_TOKEN")

    if not all([client_id, client_secret, refresh_token]):
        print(
            "Erro: GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET e GOOGLE_REFRESH_TOKEN "
            "devem estar no .env",
            file=sys.stderr,
        )
        sys.exit(1)

    creds = Credentials(
        token=None,
        refresh_token=refresh_token,
        token_uri="https://oauth2.googleapis.com/token",
        client_id=client_id,
        client_secret=client_secret,
        scopes=escopos,
    )
    try:
        creds.refresh(Request())
    except Exception as e:
        print(
            f"Erro ao autenticar {servico}: {e}\n"
            f"Verifique se o GOOGLE_REFRESH_TOKEN tem escopo '{escopo_curto}'.\n"
            "Se não tiver, gere um novo token com o escopo correto.",
            file=sys.stderr,
        )
        sys.exit(1)
    _salvar_token(creds, arquivo_token)
    return creds
