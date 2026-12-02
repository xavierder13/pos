// src/pages/help/HelpCenterPage.jsx — the Help Center (/help): search the user guide, or browse it by category.
// Lists only the articles this user may read (utils/helpSearch.visibleArticles). `?q=` holds the search and
// `?category=` a chosen category, so both survive a refresh and the Back button.

import { useMemo } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { Card, Col, Empty, Flex, Input, List, Row, Tag, Typography } from 'antd';
import { ArrowRightOutlined, BookOutlined, SearchOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import useAuth from '../../hooks/useAuth';
import { HELP_CATEGORIES } from '../../config/helpGuide';
import { categoryByKey, searchArticles, visibleArticles } from '../../utils/helpSearch';
import { COLORS } from '../../utils/theme';

const ArticleList = ({ articles }) => (
  <List dataSource={articles} locale={{ emptyText: <Empty description="No article matches. Try other words." /> }}
    renderItem={(a) => (
      <List.Item>
        <List.Item.Meta
          title={<Link to={`/help/${a.id}`}>{a.title}</Link>}
          description={<>{a.summary} <Tag style={{ marginLeft: 4 }}>{categoryByKey(a.category)?.title}</Tag></>} />
      </List.Item>
    )} />
);

const HelpCenterPage = () => {
  const { can } = useAuth();
  const [params, setParams] = useSearchParams();
  const query = params.get('q') ?? '';
  const categoryKey = params.get('category');
  const articles = useMemo(() => visibleArticles(can), [can]);
  const results = useMemo(() => searchArticles(articles, query), [articles, query]);
  const category = categoryKey ? categoryByKey(categoryKey) : null;
  const categories = HELP_CATEGORIES.map((c) => ({ ...c, articles: articles.filter((a) => a.category === c.key) })).filter((c) => c.articles.length);

  const search = (value) => setParams(value.trim() ? { q: value } : {});

  return (
    <>
      <PageHeader title="Help Center" subtitle="The user guide: how each feature works, step by step, and what you should see." />

      <Card style={{ marginBottom: 20 }}>
        <Typography.Title level={5} style={{ marginTop: 0 }}>What do you need help with?</Typography.Title>
        <Input.Search size="large" allowClear placeholder="Search the guide, e.g. senior discount, return, Z reading"
          prefix={<SearchOutlined />} defaultValue={query} key={query} onSearch={search}
          onChange={(e) => !e.target.value && search('')} enterButton="Search" />
        <Flex gap={8} wrap style={{ marginTop: 12 }}>
          <Typography.Text type="secondary">Start here:</Typography.Text>
          {['how-it-works', 'walkthrough', 'register-sell', 'errors'].filter((id) => articles.some((a) => a.id === id)).map((id) => (
            <Link key={id} to={`/help/${id}`}><Tag color="volcano" style={{ cursor: 'pointer' }}>{articles.find((a) => a.id === id).title}</Tag></Link>
          ))}
        </Flex>
      </Card>

      {query ? (
        <Card title={`${results.length} article${results.length === 1 ? '' : 's'} for "${query}"`}>
          <ArticleList articles={results} />
        </Card>
      ) : category ? (
        <Card title={category.title} extra={<Link to="/help">All categories</Link>}>
          <Typography.Paragraph type="secondary">{category.description}</Typography.Paragraph>
          <ArticleList articles={articles.filter((a) => a.category === category.key)} />
        </Card>
      ) : (
        <Row gutter={[16, 16]}>
          {categories.map((c) => (
            <Col key={c.key} xs={24} md={12} xl={8}>
              <Card style={{ height: '100%' }}
                title={<Flex align="center" gap={8}><BookOutlined style={{ color: COLORS.accent }} />{c.title}</Flex>}
                extra={<Typography.Text type="secondary">{c.articles.length}</Typography.Text>}>
                <Typography.Paragraph type="secondary">{c.description}</Typography.Paragraph>
                <Flex vertical gap={6}>
                  {c.articles.slice(0, 5).map((a) => <Link key={a.id} to={`/help/${a.id}`}>{a.title}</Link>)}
                </Flex>
                {c.articles.length > 5 && (
                  <Link to={`/help?category=${c.key}`} style={{ display: 'inline-block', marginTop: 10 }}>
                    All {c.articles.length} articles <ArrowRightOutlined />
                  </Link>
                )}
              </Card>
            </Col>
          ))}
        </Row>
      )}
    </>
  );
};

export default HelpCenterPage;
