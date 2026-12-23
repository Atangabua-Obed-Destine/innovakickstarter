# Are staging and production twins?

`envs/` holds a copy of MungoCash's environment files (fictional). You only read and compare them: nothing is applied.

    python tools/compare_envs.py             staging against prod
    python tools/compare_envs.py dev prod    dev against prod
    python -m unittest discover -s tests     self-check

Change only `envs/staging/` and `tools/allowed_differences.py`. Python 3, no extra libraries.
